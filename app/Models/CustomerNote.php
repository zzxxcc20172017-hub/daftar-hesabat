<?php

namespace App\Models;

class CustomerNote extends TenantModel
{
    protected $casts = ["follow_up_date" => "date:Y-m-d"];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
