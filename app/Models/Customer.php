<?php

namespace App\Models;

class Customer extends TenantModel
{
    protected $casts = ["opening_balance" => "float", "credit_limit" => "float", "active" => "boolean"];

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function followUps()
    {
        return $this->hasMany(CustomerNote::class);
    }
}
