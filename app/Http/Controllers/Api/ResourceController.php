<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Stock;
use App\Support\Numbering;
use App\Support\Owned;
use App\Support\Resources;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** CRUD عام لكل الموارد المسجلة في App\Support\Resources */
class ResourceController extends Controller
{
    private function cfg(Request $r, string $resource): array
    {
        $cfg = Resources::get($resource);
        $user = $r->user();
        $ok = collect($cfg['perm'])->contains(fn ($m) => $user->can_($m) || ($r->isMethod('GET') && $user->can_($m.'.read')));
        abort_unless($ok, 403, 'ليس لديك صلاحية لهذه العملية.');

        return $cfg;
    }

    public function index(Request $r, string $resource)
    {
        $cfg = $this->cfg($r, $resource);
        $q = ($cfg['model'])::query()->with($cfg['with'] ?? []);

        if (($s = trim((string) $r->query('q'))) !== '' && ! empty($cfg['search'])) {
            $q->where(function ($w) use ($cfg, $s) {
                foreach ($cfg['search'] as $f) {
                    $w->orWhere($f, 'like', "%{$s}%");
                }
            });
        }
        foreach ($cfg['filters'] ?? [] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->query($f));
            }
        }
        if ($r->filled('from') && $resource === 'appointments') {
            $q->where('starts_at', '>=', $r->query('from'));
        }
        $order = $cfg['order'] ?? 'id';
        str_starts_with($order, '-') ? $q->orderByDesc(substr($order, 1)) : $q->orderBy($order);

        $page = $q->paginate(min((int) $r->query('per_page', $cfg['per_page'] ?? 30), 500));

        if (in_array($resource, ['customers', 'suppliers', 'products'])) {
            $page->getCollection()->transform(fn ($m) => $this->decorate($resource, $m));
        }

        return $page;
    }

    public function show(Request $r, string $resource, int $id)
    {
        $cfg = $this->cfg($r, $resource);
        $m = ($cfg['model'])::with($cfg['with'] ?? [])->findOrFail($id);

        return $this->decorate($resource, $m);
    }

    public function store(Request $r, string $resource, Ledger $ledger, Stock $stock)
    {
        $cfg = $this->cfg($r, $resource);
        $rules = Owned::apply($cfg['rules']);
        if ($resource === 'products') {
            $rules += ['opening_qty' => 'nullable|numeric|min:0', 'warehouse_id' => ['nullable', 'integer', Owned::for('warehouse_id')]];
        }
        $data = $r->validate($rules);

        return DB::transaction(function () use ($cfg, $data, $resource, $r, $ledger, $stock) {
            $opening = (float) ($data['opening_qty'] ?? 0);
            $wh = $data['warehouse_id'] ?? null;
            unset($data['opening_qty'], $data['warehouse_id']);

            if (! empty($cfg['code'])) {
                $field = $cfg['code_field'] ?? 'code';
                $data[$field] ??= Numbering::next($cfg['code']);
            }
            $m = ($cfg['model'])::create($data)->refresh();

            // رصيد افتتاحي للمخزون
            if ($resource === 'products' && $opening > 0 && $m->type === 'product') {
                $stock->move($m, $wh ?? $stock->defaultWarehouseId(), $opening, 'opening', $m->cost_price, 'product', $m->id);
                $ledger->post(now()->toDateString(), 'رصيد افتتاحي للصنف '.$m->name, 'opening_stock', $m->id, [
                    ['account' => 'inventory', 'debit' => round($opening * $m->cost_price, 2)],
                    ['account' => 'opening', 'credit' => round($opening * $m->cost_price, 2)],
                ]);
            }
            if ($resource === 'warehouses' && $m->is_default) {
                ($cfg['model'])::where('id', '!=', $m->id)->update(['is_default' => false]);
            }

            return response()->json($this->decorate($resource, $m->fresh($cfg['with'] ?? [])), 201);
        });
    }

    public function update(Request $r, string $resource, int $id)
    {
        $cfg = $this->cfg($r, $resource);
        $m = ($cfg['model'])::findOrFail($id);
        $rules = collect(Owned::apply($cfg['rules']))->map(function ($rule) {
            $rule = is_array($rule) ? $rule : explode('|', $rule);

            return array_merge(['sometimes'], array_values(array_filter($rule, fn ($x) => $x !== 'required')));
        })->all();
        $data = $r->validate($rules);

        if ($m instanceof Account && $m->system_key && isset($data['type']) && $data['type'] !== $m->type) {
            abort(422, 'لا يمكن تغيير نوع حساب نظامي.');
        }
        if (isset($data['parent_id']) && $m instanceof Account && $data['parent_id'] == $m->id) {
            abort(422, 'لا يمكن جعل الحساب أباً لنفسه.');
        }
        $m->update($data);
        if ($resource === 'warehouses' && $m->is_default) {
            ($cfg['model'])::where('id', '!=', $m->id)->update(['is_default' => false]);
        }

        return $this->decorate($resource, $m->fresh($cfg['with'] ?? []));
    }

    public function destroy(Request $r, string $resource, int $id)
    {
        $cfg = $this->cfg($r, $resource);
        $m = ($cfg['model'])::findOrFail($id);
        if ($m instanceof Account && ($m->system_key || $m->lines()->exists() || $m->children()->exists())) {
            return response()->json(['message' => 'لا يمكن حذف حساب نظامي أو عليه حركات أو له حسابات فرعية.'], 422);
        }
        try {
            $m->delete();
        } catch (QueryException) {
            return response()->json(['message' => 'لا يمكن الحذف لوجود عمليات مرتبطة بهذا السجل. يمكنك إيقافه بدلاً من ذلك.'], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function decorate(string $resource, $m)
    {
        $reports = app(Reports::class);
        if ($m instanceof Customer) {
            $m->setAttribute('balance', $reports->customerBalance($m));
        } elseif ($m instanceof Supplier) {
            $m->setAttribute('balance', $reports->supplierBalance($m));
        } elseif ($m instanceof Product) {
            $m->setAttribute('stock', app(Stock::class)->qty($m->id));
        }

        return $m;
    }
}
