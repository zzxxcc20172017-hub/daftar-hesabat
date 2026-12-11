<?php

namespace App\Models;

class StockLevel extends TenantModel
{
    protected $casts = ["qty" => "float"];

    public $timestamps = false;

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
