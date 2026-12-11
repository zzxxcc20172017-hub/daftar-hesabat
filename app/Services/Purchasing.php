<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Support\Numbering;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** فواتير الشراء، أوامر الشراء، ومرتجعات المشتريات. */
class Purchasing
{
    public function __construct(private Ledger $ledger, private Stock $stock, private Payments $payments) {}

    public function save(array $data, ?Purchase $purchase = null): Purchase
    {
        return DB::transaction(function () use ($data, $purchase) {
            if ($purchase && ! in_array($purchase->status, ['draft'])) {
                throw ValidationException::withMessages(['status' => 'لا يمكن تعديل فاتورة شراء مستلمة. ألغها أولاً.']);
            }
            $type = $purchase->type ?? ($data['type'] ?? 'purchase');
            $purchase ??= new Purchase([
                'type' => $type,
                'number' => Numbering::next($type),
                'status' => 'draft',
                'user_id' => auth()->id(),
            ]);
            $purchase->fill([
                'supplier_id' => $data['supplier_id'] ?? $purchase->supplier_id,
                'supplier_invoice_no' => $data['supplier_invoice_no'] ?? $purchase->supplier_invoice_no,
                'warehouse_id' => $data['warehouse_id'] ?? $purchase->warehouse_id ?? $this->stock->defaultWarehouseId(),
                'related_purchase_id' => $data['related_purchase_id'] ?? $purchase->related_purchase_id,
                'date' => $data['date'] ?? $purchase->date ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? $purchase->due_date,
                'notes' => $data['notes'] ?? $purchase->notes,
            ]);
            $purchase->save();
            $this->setItems($purchase, $data['items'] ?? [], (bool) ($data['prices_include_tax'] ?? false));

            if (! empty($data['receive']) && $purchase->type !== 'order') {
                $this->receive($purchase);
            }
            if (! empty($data['payment']['amount']) && $purchase->type === 'purchase' && $purchase->status !== 'draft') {
                $p = $data['payment'];
                $this->payments->record([
                    'direction' => 'out',
                    'amount' => min((float) $p['amount'], $purchase->fresh()->balance),
                    'method' => $p['method'] ?? 'cash',
                    'account_id' => $p['account_id'] ?? null,
                    'purchase_id' => $purchase->id,
                    'date' => $purchase->date->toDateString(),
                ]);
            }

            return $purchase->fresh(['items.product', 'supplier', 'payments']);
        });
    }

    private function setItems(Purchase $purchase, array $items, bool $inclusive): void
    {
        if (! count($items)) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }
        $purchase->items()->delete();
        $defaultRate = app(Tenant::class)->company()?->vat_rate ?? 15;
        $sub = $disc = $tax = $total = 0;
        foreach ($items as $it) {
            $product = ! empty($it['product_id']) ? Product::findOrFail($it['product_id']) : null;
            $qty = (float) $it['qty'];
            $rate = (float) ($it['tax_rate'] ?? $product?->tax_rate ?? $defaultRate);
            $cost = (float) ($it['unit_cost'] ?? $product?->cost_price ?? 0);
            if ($inclusive) {
                $cost = round($cost / (1 + $rate / 100), 4);
            }
            $gross = round($qty * $cost, 2);
            $d = round((float) ($it['discount'] ?? 0), 2);
            $net = $gross - $d;
            $t = round($net * $rate / 100, 2);
            $purchase->items()->create([
                'product_id' => $product?->id,
                'description' => $it['description'] ?? $product?->name ?? '-',
                'qty' => $qty, 'unit_cost' => $cost, 'discount' => $d,
                'tax_rate' => $rate, 'tax' => $t, 'total' => round($net + $t, 2),
            ]);
            $sub += $gross;
            $disc += $d;
            $tax += $t;
            $total += $net + $t;
        }
        $purchase->update([
            'subtotal' => round($sub, 2), 'discount' => round($disc, 2),
            'tax' => round($tax, 2), 'total' => round($total, 2),
        ]);
    }

    /** استلام البضاعة: يدخل المخزون ويُنشئ القيد */
    public function receive(Purchase $purchase): Purchase
    {
        if ($purchase->status !== 'draft') {
            return $purchase;
        }
        $purchase->load('items.product');
        $return = $purchase->type === 'return';
        $date = $purchase->date->toDateString();
        $inv = 0;
        $other = 0;
        foreach ($purchase->items as $item) {
            $net = $item->total - $item->tax;
            if ($item->product && $item->product->isStocked()) {
                $unit = $item->qty > 0 ? $net / $item->qty : 0;
                $this->stock->move($item->product, $purchase->warehouse_id, $return ? -$item->qty : $item->qty,
                    $return ? 'return_out' : 'purchase', $unit, 'purchase', $purchase->id, $date);
                $inv += $net;
            } else {
                $other += $net;
            }
        }
        $lines = [
            ['account' => 'inventory', 'debit' => $inv],
            ['account' => 'other_expense', 'debit' => $other],
            ['account' => 'vat_in', 'debit' => $purchase->tax],
            ['account' => 'ap', 'credit' => $purchase->total],
        ];
        if ($return) {
            $lines = array_map(fn ($l) => ['account' => $l['account'], 'debit' => $l['credit'] ?? 0, 'credit' => $l['debit'] ?? 0], $lines);
        }
        $this->ledger->post($date, ($return ? 'مرتجع مشتريات ' : 'فاتورة مشتريات ').$purchase->number, 'purchase', $purchase->id, $lines);
        $purchase->update(['status' => 'received']);

        if ($return && $purchase->related_purchase_id && ($orig = Purchase::find($purchase->related_purchase_id))) {
            $applied = min($purchase->total, max(0, $orig->balance));
            $orig->paid = round($orig->paid + $applied, 2);
            $orig->save();
            $this->payments->refreshStatus($orig);
            $purchase->update(['status' => 'paid', 'paid' => $applied]);
        }

        return $purchase;
    }

    public function cancel(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase) {
            if ($purchase->payments()->exists()) {
                throw ValidationException::withMessages(['status' => 'احذف المدفوعات المرتبطة أولاً.']);
            }
            if ($purchase->status !== 'draft') {
                $this->ledger->remove('purchase', $purchase->id);
                $this->stock->reverse('purchase', $purchase->id);
            }
            $purchase->update(['status' => 'cancelled']);

            return $purchase;
        });
    }

    /** تحويل أمر شراء إلى فاتورة شراء */
    public function convertOrder(Purchase $order, bool $receive = true): Purchase
    {
        $p = $this->save([
            'type' => 'purchase',
            'supplier_id' => $order->supplier_id,
            'warehouse_id' => $order->warehouse_id,
            'receive' => $receive,
            'items' => $order->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'description' => $i->description, 'qty' => $i->qty,
                'unit_cost' => $i->unit_cost, 'discount' => $i->discount, 'tax_rate' => $i->tax_rate,
            ])->all(),
        ]);
        $order->update(['status' => 'received', 'related_purchase_id' => $p->id]);

        return $p;
    }
}
