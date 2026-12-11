<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
use App\Support\Numbering;
use App\Support\Tenant;
use App\Support\ZatcaQr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** الفواتير، عروض الأسعار، الإشعارات الدائنة، ونقاط البيع. */
class Sales
{
    public function __construct(private Ledger $ledger, private Stock $stock, private Payments $payments) {}

    public function save(array $data, ?Invoice $invoice = null): Invoice
    {
        return DB::transaction(function () use ($data, $invoice) {
            if ($invoice && $invoice->status !== 'draft' && $invoice->type !== 'quote') {
                throw ValidationException::withMessages(['status' => 'لا يمكن تعديل فاتورة صادرة. ألغها أو أصدر إشعاراً دائناً.']);
            }

            $type = $invoice->type ?? ($data['type'] ?? 'invoice');
            $invoice ??= new Invoice([
                'uuid' => (string) Str::uuid(),
                'type' => $type,
                'number' => Numbering::next($type),
                'status' => 'draft',
                'user_id' => auth()->id(),
            ]);

            $invoice->fill([
                'customer_id' => $data['customer_id'] ?? $invoice->customer_id,
                'warehouse_id' => $data['warehouse_id'] ?? $invoice->warehouse_id ?? $this->stock->defaultWarehouseId(),
                'cost_center_id' => $data['cost_center_id'] ?? $invoice->cost_center_id,
                'related_invoice_id' => $data['related_invoice_id'] ?? $invoice->related_invoice_id,
                'date' => $data['date'] ?? $invoice->date ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? $invoice->due_date,
                'notes' => $data['notes'] ?? $invoice->notes,
                'is_pos' => (bool) ($data['is_pos'] ?? $invoice->is_pos ?? false),
            ]);
            $invoice->save();

            $this->setItems($invoice, $data['items'] ?? [], (bool) ($data['prices_include_tax'] ?? false));

            if (! empty($data['issue']) && $invoice->type !== 'quote') {
                $this->issue($invoice);
            }
            if (! empty($data['payment']['amount']) && $invoice->status !== 'draft' && $invoice->type === 'invoice') {
                $p = $data['payment'];
                $this->payments->record([
                    'direction' => 'in',
                    'amount' => min((float) $p['amount'], $invoice->fresh()->balance),
                    'method' => $p['method'] ?? 'cash',
                    'account_id' => $p['account_id'] ?? null,
                    'customer_id' => $invoice->customer_id,
                    'invoice_id' => $invoice->id,
                    'date' => $invoice->date->toDateString(),
                ]);
            }

            return $invoice->fresh(['items.product', 'customer', 'payments']);
        });
    }

    private function setItems(Invoice $invoice, array $items, bool $inclusive): void
    {
        if (! count($items)) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }
        $invoice->items()->delete();
        $defaultRate = app(Tenant::class)->company()?->vat_rate ?? 15;
        $sub = $disc = $tax = $total = 0;

        foreach ($items as $it) {
            $product = ! empty($it['product_id']) ? Product::findOrFail($it['product_id']) : null;
            $qty = (float) $it['qty'];
            $rate = (float) ($it['tax_rate'] ?? $product?->tax_rate ?? $defaultRate);
            $price = (float) ($it['unit_price'] ?? $product?->sale_price ?? 0);
            if ($inclusive) {
                $price = round($price / (1 + $rate / 100), 4);
            }
            $gross = round($qty * $price, 2);
            $d = round((float) ($it['discount'] ?? 0), 2);
            $net = $gross - $d;
            $t = round($net * $rate / 100, 2);

            $invoice->items()->create([
                'product_id' => $product?->id,
                'description' => $it['description'] ?? $product?->name ?? '-',
                'qty' => $qty,
                'unit_price' => $price,
                'discount' => $d,
                'tax_rate' => $rate,
                'tax' => $t,
                'total' => round($net + $t, 2),
                'unit_cost' => $it['unit_cost'] ?? $product?->cost_price ?? 0,
            ]);
            $sub += $gross;
            $disc += $d;
            $tax += $t;
            $total += $net + $t;
        }

        $invoice->update([
            'subtotal' => round($sub, 2), 'discount' => round($disc, 2),
            'tax' => round($tax, 2), 'total' => round($total, 2),
        ]);
    }

    public function issue(Invoice $invoice): Invoice
    {
        if ($invoice->status !== 'draft') {
            return $invoice;
        }
        $invoice->load('items.product');
        $company = app(Tenant::class)->company();
        $credit = $invoice->type === 'credit_note';
        $date = $invoice->date->toDateString();

        // حركة المخزون والتكلفة
        $cost = 0;
        foreach ($invoice->items as $item) {
            if ($item->product && $item->product->isStocked()) {
                $unitCost = $this->stock->move(
                    $item->product, $invoice->warehouse_id,
                    $credit ? $item->qty : -$item->qty,
                    $credit ? 'return_in' : 'sale',
                    $credit ? $item->unit_cost : null,
                    'invoice', $invoice->id, $date
                );
                $item->update(['unit_cost' => $unitCost]);
                $cost += $unitCost * $item->qty;
            }
        }
        $cost = round($cost, 2);
        $net = round($invoice->subtotal - $invoice->discount, 2);
        $cc = $invoice->cost_center_id;

        $lines = $credit
            ? [
                ['account' => 'sales_returns', 'debit' => $net, 'cost_center_id' => $cc],
                ['account' => 'vat_out', 'debit' => $invoice->tax],
                ['account' => 'ar', 'credit' => $invoice->total],
                ['account' => 'inventory', 'debit' => $cost],
                ['account' => 'cogs', 'credit' => $cost, 'cost_center_id' => $cc],
            ]
            : [
                ['account' => 'ar', 'debit' => $invoice->total],
                ['account' => 'sales', 'credit' => $net, 'cost_center_id' => $cc],
                ['account' => 'vat_out', 'credit' => $invoice->tax],
                ['account' => 'cogs', 'debit' => $cost, 'cost_center_id' => $cc],
                ['account' => 'inventory', 'credit' => $cost],
            ];

        $this->ledger->post($date, ($credit ? 'إشعار دائن ' : 'فاتورة مبيعات ').$invoice->number, 'invoice', $invoice->id, $lines);

        $issuedAt = now();
        $invoice->update([
            'status' => 'issued',
            'issued_at' => $issuedAt,
            'cost_total' => $cost,
            'qr' => ZatcaQr::make(
                $company->name,
                (string) $company->vat_number,
                $issuedAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                number_format($invoice->total, 2, '.', ''),
                number_format($invoice->tax, 2, '.', '')
            ),
        ]);

        // الإشعار الدائن يُخصم من رصيد الفاتورة الأصلية
        if ($credit && $invoice->related_invoice_id) {
            $orig = Invoice::find($invoice->related_invoice_id);
            if ($orig) {
                $applied = min($invoice->total, max(0, $orig->balance));
                $orig->paid = round($orig->paid + $applied, 2);
                $orig->save();
                $this->payments->refreshStatus($orig);
                $invoice->update(['status' => 'paid', 'paid' => $applied]);
            }
        }

        return $invoice;
    }

    public function cancel(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            if ($invoice->payments()->exists()) {
                throw ValidationException::withMessages(['status' => 'احذف المدفوعات المرتبطة أولاً قبل إلغاء الفاتورة.']);
            }
            if ($invoice->status !== 'draft' && $invoice->type !== 'quote') {
                $this->ledger->remove('invoice', $invoice->id);
                $this->stock->reverse('invoice', $invoice->id);
            }
            if ($invoice->type === 'credit_note' && $invoice->related_invoice_id && $invoice->paid > 0) {
                $orig = Invoice::find($invoice->related_invoice_id);
                if ($orig) {
                    $orig->paid = max(0, round($orig->paid - $invoice->paid, 2));
                    $orig->save();
                    $this->payments->refreshStatus($orig);
                }
            }
            $invoice->update(['status' => 'cancelled']);

            return $invoice;
        });
    }

    /** تحويل عرض سعر إلى فاتورة */
    public function convertQuote(Invoice $quote, bool $issue = false): Invoice
    {
        $invoice = $this->save([
            'type' => 'invoice',
            'customer_id' => $quote->customer_id,
            'warehouse_id' => $quote->warehouse_id,
            'notes' => $quote->notes,
            'issue' => $issue,
            'items' => $quote->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'description' => $i->description, 'qty' => $i->qty,
                'unit_price' => $i->unit_price, 'discount' => $i->discount, 'tax_rate' => $i->tax_rate,
            ])->all(),
        ]);
        $quote->update(['status' => 'converted', 'related_invoice_id' => $invoice->id]);

        return $invoice;
    }

    /** إشعار دائن (مرتجع) من فاتورة: بكامل الأصناف أو بأصناف محددة */
    public function creditNote(Invoice $invoice, ?array $items = null): Invoice
    {
        if (! in_array($invoice->status, ['issued', 'partial', 'paid'])) {
            throw ValidationException::withMessages(['status' => 'الإشعار الدائن يصدر لفاتورة صادرة فقط.']);
        }
        $items ??= $invoice->items->map(fn ($i) => [
            'product_id' => $i->product_id, 'description' => $i->description, 'qty' => $i->qty,
            'unit_price' => $i->unit_price, 'discount' => $i->discount, 'tax_rate' => $i->tax_rate, 'unit_cost' => $i->unit_cost,
        ])->all();

        return $this->save([
            'type' => 'credit_note',
            'customer_id' => $invoice->customer_id,
            'warehouse_id' => $invoice->warehouse_id,
            'related_invoice_id' => $invoice->id,
            'items' => $items,
            'issue' => true,
        ]);
    }
}
