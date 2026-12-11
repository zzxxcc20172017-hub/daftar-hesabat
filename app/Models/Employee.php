<?php

namespace App\Models;

class Employee extends TenantModel
{
    protected $casts = [
        'hire_date' => 'date:Y-m-d', 'contract_end' => 'date:Y-m-d',
        'basic_salary' => 'float', 'housing_allowance' => 'float', 'transport_allowance' => 'float',
        'other_allowance' => 'float', 'gosi_deduction' => 'float', 'annual_leave_days' => 'float',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function allowances(): float
    {
        return $this->housing_allowance + $this->transport_allowance + $this->other_allowance;
    }
}
