<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\Ledger;
use App\Services\Stock;
use App\Support\Owned;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** أرصدة المخزون، الحركات، الجرد والتسويات، التحويل بين المستودعات */
class StockController extends Controller
{
    public function __construct(private Stock $stock, private Ledger $ledger) {}

    public function levels(Request $r)
    {
        return StockLevel::with(['product:id,name,sku,unit,cost_price,min_stock', 'warehouse:id,name'])
            ->when($r->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $r->query('warehouse_id')))
            ->when($r->filled('product_id'), fn ($q) => $q->where('product_id', $r->query('product_id')))
            ->when($r->filled('q'), fn ($q) => $q->whereHas('product', fn ($p) => $p->where('name', 'like', '%'.$r->query('q').'%')))
            ->orderByDesc('qty')->paginate(min((int) $r->query('per_page', 50), 500));
    }

    public function movements(Request $r)
    {
        return StockMovement::with(['product:id,name,unit', 'warehouse:id,name'])
            ->when($r->filled('product_id'), fn ($q) => $q->where('product_id', $r->query('product_id')))
            ->when($r->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $r->query('warehouse_id')))
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->query('type')))
            ->latest('date')->latest('id')->paginate(min((int) $r->query('per_page', 50), 500));
    }

    /**
     * جرد/تسوية: يرسل الكميات الفعلية، ويحسب النظام الفرق ويقيده على حساب تسويات المخزون.
     * items: [{product_id, counted_qty}]
     */
    public function adjust(Request $r)
    {
        $d = $r->validate([
            'warehouse_id' => ['required', 'integer', Owned::for('warehouse_id')],
            'date' => 'nullable|date',
            'notes' => 'nullable|string|max:250',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', 'integer', Owned::for('product_id')],
            'items.*.counted_qty' => 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($d) {
            $ref = crc32((string) Str::uuid());
            $date = $d['date'] ?? now()->toDateString();
            $value = 0;
            $result = [];
            foreach ($d['items'] as $it) {
                $p = Product::findOrFail($it['product_id']);
                if (! $p->isStocked()) {
                    continue;
                }
                $current = $this->stock->qty($p->id, $d['warehouse_id']);
                $diff = round($it['counted_qty'] - $current, 3);
                if ($diff == 0) {
                    continue;
                }
                $this->stock->move($p, $d['warehouse_id'], $diff, 'adjustment', $diff > 0 ? (float) $p->cost_price : null, 'adjustment', $ref, $date);
                $value += $diff * $p->cost_price;
                $result[] = ['product' => $p->name, 'before' => $current, 'after' => $it['counted_qty'], 'diff' => $diff];
            }
            $value = round($value, 2);
            if ($value != 0) {
                $this->ledger->post($date, 'تسوية جرد مخزون '.($d['notes'] ?? ''), 'adjustment', $ref, $value > 0
                    ? [['account' => 'inventory', 'debit' => $value], ['account' => 'inventory_adjust', 'credit' => $value]]
                    : [['account' => 'inventory_adjust', 'debit' => -$value], ['account' => 'inventory', 'credit' => -$value]]);
            }

            return ['adjusted' => $result, 'value' => $value];
        });
    }

    public function transfer(Request $r)
    {
        $d = $r->validate([
            'warehouse_id' => ['required', 'integer', Owned::for('warehouse_id')],
            'to_warehouse_id' => ['required', 'integer', 'different:warehouse_id', Owned::for('to_warehouse_id')],
            'date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', 'integer', Owned::for('product_id')],
            'items.*.qty' => 'required|numeric|gt:0',
        ]);

        return DB::transaction(function () use ($d) {
            $ref = crc32((string) Str::uuid());
            foreach ($d['items'] as $it) {
                $p = Product::findOrFail($it['product_id']);
                $this->stock->move($p, $d['warehouse_id'], -$it['qty'], 'transfer_out', null, 'transfer', $ref, $d['date'] ?? null, false);
                $this->stock->move($p, $d['to_warehouse_id'], $it['qty'], 'transfer_in', null, 'transfer', $ref, $d['date'] ?? null);
            }

            return ['ok' => true, 'ref' => $ref];
        });
    }
}
