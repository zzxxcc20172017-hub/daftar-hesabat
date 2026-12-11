<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'qty' => 'float', 'unit_cost' => 'float', 'discount' => 'float',
        'tax_rate' => 'float', 'tax' => 'float', 'total' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
