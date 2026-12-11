<?php

namespace App\Models;

class JournalLine extends TenantModel
{
    public $timestamps = false;

    protected $casts = ['debit' => 'float', 'credit' => 'float'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }
}
