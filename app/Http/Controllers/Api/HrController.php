<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Advance;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\Ledger;
use App\Services\Payroll;
use App\Support\Owned;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** السلف، مسير الرواتب، تسجيل الحضور السريع، ملخص الموارد البشرية */
class HrController extends Controller
{
    public function __construct(private Payroll $payroll, private Ledger $ledger) {}

    public function summary()
    {
        $today = now()->toDateString();

        return [
            'employees' => Employee::where('status', '!=', 'terminated')->count(),
            'present_today' => Attendance::where('date', $today)->whereIn('status', ['present', 'late'])->count(),
            'absent_today' => Attendance::where('date', $today)->where('status', 'absent')->count(),
            'on_leave' => Employee::where('status', 'on_leave')->count(),
            'monthly_salaries' => round(Employee::where('status', '!=', 'terminated')->get()->sum(fn ($e) => $e->basic_salary + $e->allowances()), 2),
            'advances_outstanding' => round(Advance::sum('remaining'), 2),
            'contracts_expiring' => Employee::whereNotNull('contract_end')->whereBetween('contract_end', [$today, now()->addDays(30)->toDateString()])->get(['id', 'name', 'contract_end']),
        ];
    }

    /** تسجيل حضور/انصراف بضغطة: أول ضغطة حضور والثانية انصراف */
    public function punch(Request $r)
    {
        $d = $r->validate(['employee_id' => ['required', 'integer', Owned::for('employee_id')]]);
        $att = Attendance::firstOrNew(['employee_id' => $d['employee_id'], 'date' => now()->toDateString()]);
        $now = now()->format('H:i');
        if (! $att->exists || ! $att->check_in) {
            $att->check_in = $now;
            $att->status = now()->format('H:i') > config('app.work_start', '08:15') ? 'late' : 'present';
        } else {
            $att->check_out = $now;
        }
        $att->save();

        return $att->load('employee:id,name');
    }

    public function advances(Request $r)
    {
        return Advance::with('employee:id,name')
            ->when($r->filled('employee_id'), fn ($q) => $q->where('employee_id', $r->query('employee_id')))
            ->latest('date')->paginate(50);
    }

    public function storeAdvance(Request $r)
    {
        $d = $r->validate(Owned::apply([
            'employee_id' => 'required|integer',
            'paid_from_account_id' => 'nullable|integer',
            'date' => 'nullable|date',
            'amount' => 'required|numeric|gt:0',
            'monthly_installment' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]));

        return DB::transaction(function () use ($d) {
            $d['paid_from_account_id'] ??= Account::bySystemKey('cash')->id;
            $d['date'] ??= now()->toDateString();
            $d['monthly_installment'] ??= $d['amount'];
            $a = Advance::create($d + ['remaining' => $d['amount']]);
            $this->ledger->post($d['date'], 'سلفة موظف', 'advance', $a->id, [
                ['account' => 'advances', 'debit' => $a->amount],
                ['account' => $a->paid_from_account_id, 'credit' => $a->amount],
            ]);

            return response()->json($a->load('employee:id,name'), 201);
        });
    }

    public function deleteAdvance(Advance $advance)
    {
        abort_if($advance->remaining < $advance->amount, 422, 'بدأ خصم هذه السلفة في الرواتب.');
        DB::transaction(function () use ($advance) {
            $this->ledger->remove('advance', $advance->id);
            $advance->delete();
        });

        return ['ok' => true];
    }

    public function payrolls()
    {
        return PayrollRun::latest('month')->paginate(24);
    }

    public function generatePayroll(Request $r)
    {
        $d = $r->validate(['month' => 'required|date_format:Y-m']);

        return $this->payroll->generate($d['month']);
    }

    public function showPayroll(PayrollRun $run)
    {
        return $run->load('payslips.employee:id,name,job_title,bank_iban');
    }

    /** تعديل مكافأة/خصم على قسيمة راتب قبل الترحيل */
    public function updatePayslip(Request $r, Payslip $payslip)
    {
        $run = PayrollRun::findOrFail($payslip->payroll_run_id);
        abort_if($run->status === 'posted', 422, 'المسير مُرحّل.');
        $payslip->update($r->validate(['bonus' => 'nullable|numeric|min:0', 'other_deduction' => 'nullable|numeric|min:0']));

        return $this->payroll->recalc($run);
    }

    public function postPayroll(Request $r, PayrollRun $run)
    {
        $d = $r->validate(['paid_from_account_id' => ['nullable', 'integer', Owned::for('paid_from_account_id')]]);

        return $this->payroll->post($run, $d['paid_from_account_id'] ?? Account::bySystemKey('bank')->id);
    }

    public function deletePayroll(PayrollRun $run)
    {
        abort_if($run->status === 'posted', 422, 'لا يمكن حذف مسير مُرحّل.');
        $run->delete();

        return ['ok' => true];
    }
}
