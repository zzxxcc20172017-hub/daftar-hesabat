<?php

namespace App\Models;

class Invoice extends TenantModel
{
    protected $casts = [
        'date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'issued_at' => 'datetime',
        'is_pos' => 'boolean',
        'subtotal' => 'float', 'discount' => 'float', 'tax' => 'float',
        'total' => 'float', 'paid' => 'float', 'cost_total' => 'float',
    ];

    protected $appends = ['balance'];

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function related()
    {
        return $this->belongsTo(Invoice::class, 'related_invoice_id');
    }

    public function getBalanceAttribute(): float
    {
        return round($this->total - $this->paid, 2);
    }
}
