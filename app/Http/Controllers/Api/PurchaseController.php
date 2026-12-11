<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\Purchasing;
use App\Support\Owned;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    public function __construct(private Purchasing $svc) {}

    private function rules(): array
    {
        return Owned::apply([
            'type' => 'in:purchase,order,return',
            'supplier_id' => 'nullable|integer',
            'supplier_invoice_no' => 'nullable|string|max:60',
            'warehouse_id' => 'nullable|integer',
            'related_purchase_id' => 'nullable|integer',
            'date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'prices_include_tax' => 'boolean',
            'receive' => 'boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.description' => 'nullable|string|max:250',
            'items.*.qty' => 'required|numeric|gt:0',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'payment' => 'nullable|array',
            'payment.amount' => 'nullable|numeric|min:0',
            'payment.method' => 'nullable|in:cash,card,bank,cheque',
            'payment.account_id' => 'nullable|integer',
        ]);
    }

    public function index(Request $r)
    {
        return Purchase::with('supplier:id,name')
            ->where('type', $r->query('type', 'purchase'))
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->query('status')))
            ->when($r->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $r->query('supplier_id')))
            ->when($r->filled('from'), fn ($q) => $q->where('date', '>=', $r->query('from')))
            ->when($r->filled('to'), fn ($q) => $q->where('date', '<=', $r->query('to')))
            ->when($r->filled('q'), function ($q) use ($r) {
                $s = $r->query('q');
                $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('supplier_invoice_no', 'like', "%$s%")
                    ->orWhereHas('supplier', fn ($c) => $c->where('name', 'like', "%$s%")));
            })
            ->latest('date')->latest('id')
            ->paginate(min((int) $r->query('per_page', 30), 200));
    }

    public function store(Request $r)
    {
        return response()->json($this->svc->save($r->validate($this->rules())), 201);
    }

    public function show(Purchase $purchase)
    {
        return $purchase->load(['items.product:id,name,unit', 'supplier', 'payments.account:id,name']);
    }

    public function update(Request $r, Purchase $purchase)
    {
        return $this->svc->save($r->validate($this->rules()), $purchase);
    }

    public function receive(Purchase $purchase)
    {
        abort_if($purchase->type === 'order', 422, 'أمر الشراء يُحوَّل إلى فاتورة شراء.');

        return $this->svc->receive($purchase)->fresh(['items', 'supplier']);
    }

    public function convert(Purchase $purchase)
    {
        abort_unless($purchase->type === 'order' && $purchase->status === 'draft', 422, 'هذا ليس أمر شراء مفتوحاً.');

        return $this->svc->convertOrder($purchase->load('items'));
    }

    public function cancel(Purchase $purchase)
    {
        return $this->svc->cancel($purchase);
    }

    public function destroy(Purchase $purchase)
    {
        abort_unless(in_array($purchase->status, ['draft', 'cancelled']), 422, 'ألغِ الفاتورة أولاً.');
        $purchase->delete();

        return ['ok' => true];
    }
}
