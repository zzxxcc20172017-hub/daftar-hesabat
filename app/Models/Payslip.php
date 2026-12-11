<?php

namespace App\Models;

class Payslip extends TenantModel
{
    protected $casts = ["basic" => "float", "allowances" => "float", "bonus" => "float", "absence_deduction" => "float", "gosi" => "float", "advance_deduction" => "float", "other_deduction" => "float", "net" => "float"];

    public $timestamps = false;

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
