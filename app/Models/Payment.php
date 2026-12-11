<?php

namespace App\Models;

class Payment extends TenantModel
{
    protected $casts = ["amount" => "float", "date" => "date:Y-m-d"];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
