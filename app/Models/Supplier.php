<?php

namespace App\Models;

class Supplier extends TenantModel
{
    protected $casts = ["opening_balance" => "float", "active" => "boolean"];

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }
}
