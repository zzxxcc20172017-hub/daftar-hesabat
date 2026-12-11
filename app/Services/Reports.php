<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/** التقارير المالية والتشغيلية. */
class Reports
{
    private function linesQuery(?string $from, ?string $to)
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->where('journal_entries.date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.date', '<=', $to));
    }

    /** أرصدة كل الحسابات (مدين/دائن) */
    public function balances(?string $from, ?string $to): array
    {
        $sums = $this->linesQuery($from, $to)
            ->groupBy('journal_lines.account_id')
            ->select('journal_lines.account_id', DB::raw('SUM(debit) as d'), DB::raw('SUM(credit) as c'))
            ->get()->keyBy('account_id');

        return Account::where('is_group', false)->orderBy('code')->get()->map(function ($a) use ($sums) {
            $d = (float) ($sums[$a->id]->d ?? 0);
            $c = (float) ($sums[$a->id]->c ?? 0);
            $bal = $a->isDebitNature() ? $d - $c : $c - $d;

            return ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type,
                'debit' => round($d, 2), 'credit' => round($c, 2), 'balance' => round($bal, 2)];
        })->all();
    }

    public function trialBalance(?string $from, ?string $to): array
    {
        $rows = array_values(array_filter($this->balances($from, $to), fn ($r) => $r['debit'] || $r['credit']));
        $rows = array_map(function ($r) {
            $net = $r['debit'] - $r['credit'];
            $r['balance_debit'] = $net > 0 ? round($net, 2) : 0;
            $r['balance_credit'] = $net < 0 ? round(-$net, 2) : 0;

            return $r;
        }, $rows);

        return [
            'rows' => $rows,
            'total_debit' => round(array_sum(array_column($rows, 'debit')), 2),
            'total_credit' => round(array_sum(array_column($rows, 'credit')), 2),
            'total_balance_debit' => round(array_sum(array_column($rows, 'balance_debit')), 2),
            'total_balance_credit' => round(array_sum(array_column($rows, 'balance_credit')), 2),
        ];
    }

    public function incomeStatement(?string $from, ?string $to): array
    {
        $b = collect($this->balances($from, $to));
        $rev = $b->where('type', 'revenue')->filter(fn ($r) => $r['balance'] != 0)->values();
        $exp = $b->where('type', 'expense')->filter(fn ($r) => $r['balance'] != 0)->values();
        $cogsId = Account::where('system_key', 'cogs')->value('id');
        $cogs = (float) ($b->firstWhere('id', $cogsId)['balance'] ?? 0);
        $totalRev = round($rev->sum('balance'), 2);
        $totalExp = round($exp->sum('balance'), 2);

        return [
            'revenues' => $rev, 'expenses' => $exp,
            'total_revenue' => $totalRev,
            'cogs' => round($cogs, 2),
            'gross_profit' => round($totalRev - $cogs, 2),
            'total_expenses' => $totalExp,
            'net_profit' => round($totalRev - $totalExp, 2),
        ];
    }

    public function balanceSheet(?string $asOf): array
    {
        $b = collect($this->balances(null, $asOf));
        $profit = $b->where('type', 'revenue')->sum('balance') - $b->where('type', 'expense')->sum('balance');
        $assets = $b->where('type', 'asset')->filter(fn ($r) => $r['balance'] != 0)->values();
        $liab = $b->where('type', 'liability')->filter(fn ($r) => $r['balance'] != 0)->values();
        $eq = $b->where('type', 'equity')->filter(fn ($r) => $r['balance'] != 0)->values();
        $totalEq = round($eq->sum('balance') + $profit, 2);

        return [
            'assets' => $assets, 'liabilities' => $liab, 'equity' => $eq,
            'current_profit' => round($profit, 2),
            'total_assets' => round($assets->sum('balance'), 2),
            'total_liabilities' => round($liab->sum('balance'), 2),
            'total_equity' => $totalEq,
            'balanced' => abs($assets->sum('balance') - $liab->sum('balance') - $totalEq) < 0.05,
        ];
    }

    /** دفتر الأستاذ لحساب مع رصيد تراكمي */
    public function ledger(int $accountId, ?string $from, ?string $to): array
    {
        $acc = Account::findOrFail($accountId);
        $opening = 0;
        if ($from) {
            $o = $this->linesQuery(null, null)->where('journal_lines.account_id', $accountId)
                ->where('journal_entries.date', '<', $from)
                ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();
            $opening = $acc->isDebitNature() ? $o->d - $o->c : $o->c - $o->d;
        }
        $running = $opening;
        $rows = $this->linesQuery($from, $to)->where('journal_lines.account_id', $accountId)
            ->orderBy('journal_entries.date')->orderBy('journal_entries.id')
            ->get(['journal_entries.date', 'journal_entries.number', 'journal_entries.description', 'journal_entries.id as entry_id', 'debit', 'credit', 'memo'])
            ->map(function ($l) use (&$running, $acc) {
                $running += $acc->isDebitNature() ? $l->debit - $l->credit : $l->credit - $l->debit;

                return ['date' => $l->date, 'number' => $l->number, 'description' => $l->memo ?: $l->description,
                    'entry_id' => $l->entry_id, 'debit' => (float) $l->debit, 'credit' => (float) $l->credit, 'balance' => round($running, 2)];
            });

        return ['account' => $acc, 'opening' => round($opening, 2), 'rows' => $rows, 'closing' => round($running, 2)];
    }

    /** إقرار ضريبة القيمة المضافة */
    public function vat(?string $from, ?string $to): array
    {
        $inv = fn ($type) => Invoice::where('type', $type)->whereNotIn('status', ['draft', 'cancelled'])
            ->when($from, fn ($q) => $q->where('date', '>=', $from))->when($to, fn ($q) => $q->where('date', '<=', $to));
        $pur = fn ($type) => Purchase::where('type', $type)->whereNotIn('status', ['draft', 'cancelled'])
            ->when($from, fn ($q) => $q->where('date', '>=', $from))->when($to, fn ($q) => $q->where('date', '<=', $to));
        $exp = Expense::query()->when($from, fn ($q) => $q->where('date', '>=', $from))->when($to, fn ($q) => $q->where('date', '<=', $to));

        $salesNet = $inv('invoice')->sum(DB::raw('subtotal - discount')) - $inv('credit_note')->sum(DB::raw('subtotal - discount'));
        $salesVat = $inv('invoice')->sum('tax') - $inv('credit_note')->sum('tax');
        $purNet = $pur('purchase')->sum(DB::raw('subtotal - discount')) - $pur('return')->sum(DB::raw('subtotal - discount')) + (clone $exp)->sum('amount');
        $purVat = $pur('purchase')->sum('tax') - $pur('return')->sum('tax') + (clone $exp)->sum('tax');

        return [
            'sales_taxable' => round($salesNet, 2),
            'output_vat' => round($salesVat, 2),
            'purchases_taxable' => round($purNet, 2),
            'input_vat' => round($purVat, 2),
            'net_vat_due' => round($salesVat - $purVat, 2),
        ];
    }

    public function customerBalance(Customer $c): float
    {
        $inv = Invoice::where('customer_id', $c->id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])->sum('total');
        $cn = Invoice::where('customer_id', $c->id)->where('type', 'credit_note')->whereNotIn('status', ['draft', 'cancelled'])->sum('total');
        $paid = Payment::where('customer_id', $c->id)->where('direction', 'in')->sum('amount');

        return round($c->opening_balance + $inv - $cn - $paid, 2);
    }

    public function supplierBalance(Supplier $s): float
    {
        $p = Purchase::where('supplier_id', $s->id)->where('type', 'purchase')->whereNotIn('status', ['draft', 'cancelled'])->sum('total');
        $r = Purchase::where('supplier_id', $s->id)->where('type', 'return')->whereNotIn('status', ['draft', 'cancelled'])->sum('total');
        $paid = Payment::where('supplier_id', $s->id)->where('direction', 'out')->sum('amount');

        return round($s->opening_balance + $p - $r - $paid, 2);
    }

    /** كشف حساب عميل أو مورد */
    public function statement(string $kind, int $id): array
    {
        $rows = collect();
        if ($kind === 'customer') {
            $party = Customer::findOrFail($id);
            Invoice::where('customer_id', $id)->whereIn('type', ['invoice', 'credit_note'])->whereNotIn('status', ['draft', 'cancelled'])->get()
                ->each(fn ($i) => $rows->push(['date' => $i->date->toDateString(), 'ref' => $i->number,
                    'description' => $i->type === 'invoice' ? 'فاتورة مبيعات' : 'إشعار دائن',
                    'debit' => $i->type === 'invoice' ? $i->total : 0, 'credit' => $i->type === 'credit_note' ? $i->total : 0]));
            Payment::where('customer_id', $id)->where('direction', 'in')->get()
                ->each(fn ($p) => $rows->push(['date' => $p->date->toDateString(), 'ref' => $p->number, 'description' => 'سند قبض', 'debit' => 0, 'credit' => $p->amount]));
        } else {
            $party = Supplier::findOrFail($id);
            Purchase::where('supplier_id', $id)->whereIn('type', ['purchase', 'return'])->whereNotIn('status', ['draft', 'cancelled'])->get()
                ->each(fn ($i) => $rows->push(['date' => $i->date->toDateString(), 'ref' => $i->number,
                    'description' => $i->type === 'purchase' ? 'فاتورة شراء' : 'مرتجع مشتريات',
                    'debit' => $i->type === 'return' ? $i->total : 0, 'credit' => $i->type === 'purchase' ? $i->total : 0]));
            Payment::where('supplier_id', $id)->where('direction', 'out')->get()
                ->each(fn ($p) => $rows->push(['date' => $p->date->toDateString(), 'ref' => $p->number, 'description' => 'سند صرف', 'debit' => $p->amount, 'credit' => 0]));
        }
        $bal = (float) $party->opening_balance;
        $sign = $kind === 'customer' ? 1 : -1;
        $rows = $rows->sortBy('date')->values()->map(function ($r) use (&$bal, $sign) {
            $bal += $sign * ($r['debit'] - $r['credit']);
            $r['balance'] = round($bal, 2);

            return $r;
        });

        return ['party' => $party, 'opening' => (float) $party->opening_balance, 'rows' => $rows, 'balance' => round($bal, 2)];
    }

    /** أعمار الديون للعملاء */
    public function aging(): array
    {
        $today = now()->startOfDay();
        $buckets = [];
        Invoice::with('customer:id,name')->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->get()
            ->each(function ($i) use (&$buckets, $today) {
                $days = (int) ($i->due_date ?? $i->date)->diffInDays($today, false);
                $key = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'over90')));
                $cid = $i->customer_id ?? 0;
                $buckets[$cid] ??= ['customer' => $i->customer?->name ?? 'بدون عميل', 'current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'over90' => 0, 'total' => 0];
                $buckets[$cid][$key] += $i->balance;
                $buckets[$cid]['total'] += $i->balance;
            });

        return array_values($buckets);
    }

    public function sales(?string $from, ?string $to, string $groupBy = 'day'): array
    {
        $base = Invoice::where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])
            ->when($from, fn ($q) => $q->where('date', '>=', $from))->when($to, fn ($q) => $q->where('date', '<=', $to));

        if ($groupBy === 'product') {
            $rows = InvoiceItem::query()->joinSub((clone $base)->select('id'), 'inv', 'inv.id', '=', 'invoice_items.invoice_id')
                ->groupBy('description')
                ->selectRaw('description as label, SUM(qty) as qty, SUM(total - tax) as net, SUM(total) as total, SUM(qty * unit_cost) as cost')
                ->orderByDesc('total')->get();
        } elseif ($groupBy === 'customer') {
            $rows = (clone $base)->leftJoin('customers', 'customers.id', '=', 'invoices.customer_id')
                ->groupBy('customers.name')
                ->selectRaw("COALESCE(customers.name, 'بدون عميل') as label, COUNT(*) as count, SUM(invoices.total - invoices.tax) as net, SUM(invoices.total) as total, SUM(invoices.cost_total) as cost")
                ->orderByDesc('total')->get();
        } else {
            $rows = (clone $base)->groupBy('date')
                ->selectRaw('date as label, COUNT(*) as count, SUM(total - tax) as net, SUM(total) as total, SUM(cost_total) as cost')
                ->orderBy('date')->get();
        }

        return [
            'rows' => $rows->map(fn ($r) => array_map(fn ($v) => is_numeric($v) ? round((float) $v, 2) : (string) $v, $r->toArray())),
            'total' => round((clone $base)->sum('total'), 2),
            'tax' => round((clone $base)->sum('tax'), 2),
            'cost' => round((clone $base)->sum('cost_total'), 2),
        ];
    }

    public function inventory(): array
    {
        $rows = Product::where('type', 'product')->orderBy('name')->get()->map(function ($p) {
            $qty = (float) StockLevel::where('product_id', $p->id)->sum('qty');

            return ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit, 'qty' => $qty,
                'cost' => $p->cost_price, 'value' => round($qty * $p->cost_price, 2),
                'sale_price' => $p->sale_price, 'min_stock' => $p->min_stock, 'low' => $qty <= $p->min_stock];
        });

        return ['rows' => $rows, 'total_value' => round($rows->sum('value'), 2), 'low_count' => $rows->where('low', true)->count()];
    }

    public function dashboard(): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $sales = fn ($from) => Invoice::where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])->where('date', '>=', $from)->sum('total');
        $cashIds = Account::whereIn('system_key', ['cash', 'bank', 'card'])->pluck('id')->all();
        $cash = collect($this->balances(null, null))->whereIn('id', $cashIds)->sum('balance');
        $income = $this->incomeStatement($monthStart, $today);

        $last30 = Invoice::where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])
            ->where('date', '>=', now()->subDays(29)->toDateString())
            ->groupBy('date')->selectRaw('date, SUM(total) as total')->orderBy('date')->pluck('total', 'date');
        $chart = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $chart[] = ['date' => $d, 'total' => round((float) ($last30[$d] ?? 0), 2)];
        }

        return [
            'company' => app(Tenant::class)->company()?->only(['name', 'currency']),
            'sales_today' => round($sales($today), 2),
            'sales_month' => round($sales($monthStart), 2),
            'profit_month' => $income['net_profit'],
            'expenses_month' => $income['total_expenses'],
            'cash_balance' => round($cash, 2),
            'receivables' => round(Invoice::where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->get()->sum('balance'), 2),
            'payables' => round(Purchase::where('type', 'purchase')->whereIn('status', ['received', 'partial'])->get()->sum('balance'), 2),
            'low_stock' => $this->inventory()['low_count'],
            'invoices_count_month' => Invoice::where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])->where('date', '>=', $monthStart)->count(),
            'chart' => $chart,
            'recent_invoices' => Invoice::with('customer:id,name')->where('type', 'invoice')->latest('id')->limit(6)
                ->get(['id', 'number', 'customer_id', 'date', 'total', 'paid', 'status']),
        ];
    }
}
