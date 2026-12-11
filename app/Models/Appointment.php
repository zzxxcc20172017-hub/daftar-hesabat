<?php

namespace App\Models;

class Appointment extends TenantModel
{
    protected $casts = ["starts_at" => "datetime"];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
