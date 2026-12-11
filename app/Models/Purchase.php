<?php

namespace App\Models;

class Purchase extends TenantModel
{
    protected $casts = [
        'date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'subtotal' => 'float', 'discount' => 'float', 'tax' => 'float',
        'total' => 'float', 'paid' => 'float',
    ];

    protected $appends = ['balance'];

    public function items()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function getBalanceAttribute(): float
    {
        return round($this->total - $this->paid, 2);
    }
}
