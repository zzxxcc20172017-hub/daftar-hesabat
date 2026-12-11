<?php

namespace App\Models;

class Advance extends TenantModel
{
    protected $casts = ["amount" => "float", "monthly_installment" => "float", "remaining" => "float", "date" => "date:Y-m-d"];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
