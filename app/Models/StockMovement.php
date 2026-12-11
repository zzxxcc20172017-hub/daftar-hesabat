<?php

namespace App\Models;

class StockMovement extends TenantModel
{
    protected $casts = ["qty" => "float", "unit_cost" => "float", "date" => "date:Y-m-d"];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
