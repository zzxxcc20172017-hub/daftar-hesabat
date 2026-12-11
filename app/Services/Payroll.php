<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\PayrollRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** مسير الرواتب الشهري: الأساسي + البدلات − الغياب − التأمينات − أقساط السلف. */
class Payroll
{
    public function __construct(private Ledger $ledger) {}

    public function generate(string $month): PayrollRun
    {
        return DB::transaction(function () use ($month) {
            $run = PayrollRun::firstOrCreate(['month' => $month], ['status' => 'draft']);
            if ($run->status === 'posted') {
                throw ValidationException::withMessages(['month' => 'تم ترحيل مسير هذا الشهر مسبقاً.']);
            }
            $run->payslips()->delete();
            $start = Carbon::parse($month.'-01');
            $end = $start->copy()->endOfMonth();

            foreach (Employee::where('status', '!=', 'terminated')->get() as $e) {
                $gross = $e->basic_salary + $e->allowances();
                $absent = Attendance::where('employee_id', $e->id)->where('status', 'absent')
                    ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->count();
                $absence = round($gross / 30 * $absent, 2);
                $advance = round((float) Advance::where('employee_id', $e->id)->where('remaining', '>', 0)->get()
                    ->sum(fn ($a) => min($a->remaining, $a->monthly_installment ?: $a->remaining)), 2);
                $net = round($gross - $absence - $e->gosi_deduction - $advance, 2);

                $run->payslips()->create([
                    'company_id' => $run->company_id,
                    'employee_id' => $e->id,
                    'basic' => $e->basic_salary,
                    'allowances' => $e->allowances(),
                    'absence_deduction' => $absence,
                    'gosi' => $e->gosi_deduction,
                    'advance_deduction' => $advance,
                    'net' => $net,
                ]);
            }

            return $this->recalc($run);
        });
    }

    public function recalc(PayrollRun $run): PayrollRun
    {
        $slips = $run->payslips()->get();
        foreach ($slips as $s) {
            $s->net = round($s->basic + $s->allowances + $s->bonus - $s->absence_deduction - $s->gosi - $s->advance_deduction - $s->other_deduction, 2);
            $s->save();
        }
        $run->update([
            'total_gross' => round($slips->sum(fn ($s) => $s->basic + $s->allowances + $s->bonus), 2),
            'total_deductions' => round($slips->sum(fn ($s) => $s->absence_deduction + $s->gosi + $s->advance_deduction + $s->other_deduction), 2),
            'total_net' => round($slips->sum('net'), 2),
        ]);

        return $run->load('payslips.employee');
    }

    public function post(PayrollRun $run, int $paidFromAccountId): PayrollRun
    {
        return DB::transaction(function () use ($run, $paidFromAccountId) {
            if ($run->status === 'posted') {
                return $run;
            }
            $slips = $run->payslips()->get();
            $absence = $slips->sum('absence_deduction');
            $expense = round($run->total_gross - $absence, 2);

            $this->ledger->post(Carbon::parse($run->month.'-01')->endOfMonth()->toDateString(), 'مسير رواتب '.$run->month, 'payroll', $run->id, [
                ['account' => 'salaries', 'debit' => $expense],
                ['account' => 'gosi_payable', 'credit' => $slips->sum('gosi')],
                ['account' => 'advances', 'credit' => $slips->sum('advance_deduction')],
                ['account' => 'other_income', 'credit' => $slips->sum('other_deduction')],
                ['account' => $paidFromAccountId, 'credit' => $run->total_net],
            ]);

            // خصم أقساط السلف
            foreach ($slips as $s) {
                $left = $s->advance_deduction;
                foreach (Advance::where('employee_id', $s->employee_id)->where('remaining', '>', 0)->orderBy('date')->get() as $a) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($a->remaining, $left);
                    $a->update(['remaining' => round($a->remaining - $take, 2)]);
                    $left -= $take;
                }
            }
            $run->update(['status' => 'posted', 'paid_from_account_id' => $paidFromAccountId]);

            return $run->load('payslips.employee');
        });
    }
}
