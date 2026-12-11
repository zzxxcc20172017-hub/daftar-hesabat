<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Services\Ledger;
use App\Services\Payments;
use App\Support\Numbering;
use App\Support\Owned;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** سندات القبض والصرف، المصروفات، القيود اليدوية */
class FinanceController extends Controller
{
    public function __construct(private Payments $payments, private Ledger $ledger) {}

    // ───── المدفوعات ─────
    public function payments(Request $r)
    {
        return Payment::with(['customer:id,name', 'supplier:id,name', 'account:id,name'])
            ->when($r->filled('direction'), fn ($q) => $q->where('direction', $r->query('direction')))
            ->when($r->filled('customer_id'), fn ($q) => $q->where('customer_id', $r->query('customer_id')))
            ->when($r->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $r->query('supplier_id')))
            ->when($r->filled('from'), fn ($q) => $q->where('date', '>=', $r->query('from')))
            ->when($r->filled('to'), fn ($q) => $q->where('date', '<=', $r->query('to')))
            ->latest('date')->latest('id')->paginate(min((int) $r->query('per_page', 30), 200));
    }

    public function storePayment(Request $r)
    {
        $d = $r->validate(Owned::apply([
            'direction' => 'required|in:in,out',
            'amount' => 'required|numeric|gt:0',
            'method' => 'nullable|in:cash,card,bank,cheque',
            'account_id' => 'nullable|integer',
            'customer_id' => 'nullable|integer|required_without_all:supplier_id,invoice_id,purchase_id',
            'supplier_id' => 'nullable|integer',
            'invoice_id' => 'nullable|integer',
            'purchase_id' => 'nullable|integer',
            'date' => 'nullable|date',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:250',
        ]));

        return response()->json($this->payments->record($d), 201);
    }

    public function deletePayment(Payment $payment)
    {
        $this->payments->delete($payment);

        return ['ok' => true];
    }

    // ───── المصروفات ─────
    public function expenses(Request $r)
    {
        return Expense::with(['account:id,code,name', 'paidFrom:id,name', 'supplier:id,name'])
            ->when($r->filled('account_id'), fn ($q) => $q->where('account_id', $r->query('account_id')))
            ->when($r->filled('from'), fn ($q) => $q->where('date', '>=', $r->query('from')))
            ->when($r->filled('to'), fn ($q) => $q->where('date', '<=', $r->query('to')))
            ->when($r->filled('q'), fn ($q) => $q->where('description', 'like', '%'.$r->query('q').'%'))
            ->latest('date')->latest('id')->paginate(min((int) $r->query('per_page', 30), 200));
    }

    public function storeExpense(Request $r)
    {
        $d = $r->validate(Owned::apply([
            'date' => 'nullable|date',
            'account_id' => 'required|integer',
            'paid_from_account_id' => 'nullable|integer',
            'supplier_id' => 'nullable|integer',
            'cost_center_id' => 'nullable|integer',
            'amount' => 'required|numeric|gt:0',
            'tax_included' => 'boolean',
            'taxable' => 'boolean',
            'description' => 'nullable|string|max:250',
        ]));
        $acc = Account::findOrFail($d['account_id']);
        abort_unless($acc->type === 'expense' && ! $acc->is_group, 422, 'اختر حساب مصروف فرعي.');

        return DB::transaction(function () use ($d) {
            $rate = ($d['taxable'] ?? true) ? (float) (app(Tenant::class)->company()->vat_rate) : 0;
            $amount = (float) $d['amount'];
            $net = ($d['tax_included'] ?? false) ? round($amount / (1 + $rate / 100), 2) : $amount;
            $tax = round(($d['tax_included'] ?? false) ? $amount - $net : $net * $rate / 100, 2);
            $paidFrom = $d['paid_from_account_id'] ?? Account::bySystemKey('cash')->id;

            $e = Expense::create([
                'number' => Numbering::next('expense'),
                'date' => $d['date'] ?? now()->toDateString(),
                'account_id' => $d['account_id'],
                'paid_from_account_id' => $paidFrom,
                'supplier_id' => $d['supplier_id'] ?? null,
                'cost_center_id' => $d['cost_center_id'] ?? null,
                'amount' => $net, 'tax' => $tax, 'total' => round($net + $tax, 2),
                'description' => $d['description'] ?? null,
                'user_id' => auth()->id(),
            ]);
            $this->ledger->post($e->date->toDateString(), 'مصروف '.$e->number.' '.($e->description ?? ''), 'expense', $e->id, [
                ['account' => $e->account_id, 'debit' => $net, 'cost_center_id' => $e->cost_center_id],
                ['account' => 'vat_in', 'debit' => $tax],
                ['account' => $paidFrom, 'credit' => $e->total],
            ]);

            return response()->json($e->load(['account:id,code,name', 'paidFrom:id,name']), 201);
        });
    }

    public function deleteExpense(Expense $expense)
    {
        DB::transaction(function () use ($expense) {
            $this->ledger->remove('expense', $expense->id);
            $expense->delete();
        });

        return ['ok' => true];
    }

    // ───── القيود اليومية ─────
    public function journals(Request $r)
    {
        return JournalEntry::with('lines.account:id,code,name')
            ->when($r->filled('source_type'), fn ($q) => $q->where('source_type', $r->query('source_type')))
            ->when($r->filled('from'), fn ($q) => $q->where('date', '>=', $r->query('from')))
            ->when($r->filled('to'), fn ($q) => $q->where('date', '<=', $r->query('to')))
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$r->query('q').'%')
                ->orWhere('description', 'like', '%'.$r->query('q').'%')))
            ->latest('date')->latest('id')->paginate(min((int) $r->query('per_page', 30), 200));
    }

    public function showJournal(JournalEntry $entry)
    {
        return $entry->load(['lines.account:id,code,name', 'lines.costCenter:id,name', 'user:id,name']);
    }

    public function storeJournal(Request $r)
    {
        $d = $r->validate([
            'date' => 'required|date',
            'description' => 'required|string|max:250',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => ['required', 'integer', Owned::for('account_id')],
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.memo' => 'nullable|string|max:250',
            'lines.*.cost_center_id' => ['nullable', 'integer', Owned::for('cost_center_id')],
        ]);
        foreach ($d['lines'] as $l) {
            abort_if(Account::find($l['account_id'])->is_group, 422, 'لا يمكن القيد على حساب رئيسي.');
        }

        return response()->json(DB::transaction(fn () => $this->ledger->post($d['date'], $d['description'], 'manual', null, $d['lines'])), 201);
    }

    public function deleteJournal(JournalEntry $entry)
    {
        abort_unless($entry->source_type === 'manual', 422, 'هذا القيد آلي؛ احذفه من المستند المرتبط به.');
        $entry->lines()->delete();
        $entry->delete();

        return ['ok' => true];
    }
}
