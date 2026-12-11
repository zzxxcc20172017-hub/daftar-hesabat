<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private Reports $reports) {}

    public function dashboard()
    {
        return $this->reports->dashboard();
    }

    public function show(Request $r, string $report)
    {
        $from = $r->query('from');
        $to = $r->query('to');

        return match ($report) {
            'trial-balance' => $this->reports->trialBalance($from, $to),
            'income-statement' => $this->reports->incomeStatement($from, $to),
            'balance-sheet' => $this->reports->balanceSheet($to),
            'ledger' => $this->reports->ledger((int) $r->query('account_id'), $from, $to),
            'vat' => $this->reports->vat($from, $to),
            'aging' => $this->reports->aging(),
            'sales' => $this->reports->sales($from, $to, $r->query('group_by', 'day')),
            'inventory' => $this->reports->inventory(),
            'customer-statement' => $this->reports->statement('customer', (int) $r->query('id')),
            'supplier-statement' => $this->reports->statement('supplier', (int) $r->query('id')),
            default => abort(404, 'تقرير غير معروف'),
        };
    }
}
