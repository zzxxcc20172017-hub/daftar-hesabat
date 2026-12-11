<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Purchase;
use App\Support\Numbering;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** سندات القبض من العملاء وسندات الصرف للموردين. */
class Payments
{
    public function __construct(private Ledger $ledger) {}

    public const METHOD_ACCOUNTS = ['cash' => 'cash', 'card' => 'card', 'bank' => 'bank', 'cheque' => 'bank'];

    public function record(array $d): Payment
    {
        return DB::transaction(function () use ($d) {
            $amount = round((float) $d['amount'], 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'المبلغ يجب أن يكون أكبر من صفر.']);
            }
            $in = $d['direction'] === 'in';
            $method = $d['method'] ?? 'cash';
            $accountId = $d['account_id'] ?? Account::bySystemKey(self::METHOD_ACCOUNTS[$method] ?? 'cash')->id;

            $invoice = ! empty($d['invoice_id']) ? Invoice::findOrFail($d['invoice_id']) : null;
            $purchase = ! empty($d['purchase_id']) ? Purchase::findOrFail($d['purchase_id']) : null;
            if ($invoice && $amount > $invoice->balance + 0.009) {
                throw ValidationException::withMessages(['amount' => "المبلغ أكبر من المتبقي على الفاتورة ({$invoice->balance})."]);
            }
            if ($purchase && $amount > $purchase->balance + 0.009) {
                throw ValidationException::withMessages(['amount' => "المبلغ أكبر من المتبقي على الفاتورة ({$purchase->balance})."]);
            }

            $payment = Payment::create([
                'number' => Numbering::next($in ? 'payment_in' : 'payment_out'),
                'direction' => $d['direction'],
                'customer_id' => $d['customer_id'] ?? $invoice?->customer_id,
                'supplier_id' => $d['supplier_id'] ?? $purchase?->supplier_id,
                'invoice_id' => $invoice?->id,
                'purchase_id' => $purchase?->id,
                'account_id' => $accountId,
                'date' => $d['date'] ?? now()->toDateString(),
                'amount' => $amount,
                'method' => $method,
                'reference' => $d['reference'] ?? null,
                'notes' => $d['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);

            $this->ledger->post(
                $payment->date->toDateString(),
                ($in ? 'سند قبض ' : 'سند صرف ').$payment->number,
                'payment', $payment->id,
                $in
                    ? [['account' => $accountId, 'debit' => $amount], ['account' => 'ar', 'credit' => $amount]]
                    : [['account' => 'ap', 'debit' => $amount], ['account' => $accountId, 'credit' => $amount]]
            );

            if ($doc = $invoice ?? $purchase) {
                $doc->paid = round($doc->paid + $amount, 2);
                $doc->save();
                $this->refreshStatus($doc);
            }

            return $payment->load('account');
        });
    }

    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $this->ledger->remove('payment', $payment->id);
            $doc = $payment->invoice_id ? Invoice::find($payment->invoice_id) : ($payment->purchase_id ? Purchase::find($payment->purchase_id) : null);
            if ($doc) {
                $doc->paid = max(0, round($doc->paid - $payment->amount, 2));
                $doc->save();
                $this->refreshStatus($doc);
            }
            $payment->delete();
        });
    }

    public function refreshStatus(Invoice|Purchase $doc): void
    {
        if (in_array($doc->status, ['draft', 'cancelled'])) {
            return;
        }
        $base = $doc instanceof Purchase ? 'received' : 'issued';
        $doc->status = $doc->paid >= $doc->total - 0.009 ? 'paid' : ($doc->paid > 0 ? 'partial' : $base);
        $doc->save();
    }
}
