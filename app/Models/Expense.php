<?php

namespace App\Models;

class Expense extends TenantModel
{
    protected $casts = ["amount" => "float", "tax" => "float", "total" => "float", "date" => "date:Y-m-d"];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function paidFrom()
    {
        return $this->belongsTo(Account::class, "paid_from_account_id");
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
