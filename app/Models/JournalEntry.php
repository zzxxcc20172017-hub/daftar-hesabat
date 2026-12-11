<?php

namespace App\Models;

class JournalEntry extends TenantModel
{
    protected $casts = ['date' => 'date:Y-m-d', 'total' => 'float'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
