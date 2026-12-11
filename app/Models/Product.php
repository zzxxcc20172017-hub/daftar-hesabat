<?php

namespace App\Models;

class Product extends TenantModel
{
    protected $casts = [
        'sale_price' => 'float', 'cost_price' => 'float', 'tax_rate' => 'float',
        'min_stock' => 'float', 'price_includes_tax' => 'boolean', 'active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function stockLevels()
    {
        return $this->hasMany(StockLevel::class);
    }

    public function isStocked(): bool
    {
        return $this->type === 'product';
    }
}
