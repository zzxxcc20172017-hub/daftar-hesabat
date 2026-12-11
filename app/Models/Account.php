<?php

namespace App\Models;

class Account extends TenantModel
{
    protected $casts = ['is_group' => 'boolean', 'active' => 'boolean'];

    public const TYPES = [
        'asset' => 'أصول',
        'liability' => 'خصوم',
        'equity' => 'حقوق ملكية',
        'revenue' => 'إيرادات',
        'expense' => 'مصروفات',
    ];

    public function parent()
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    /** طبيعة الحساب مدين أم دائن */
    public function isDebitNature(): bool
    {
        return in_array($this->type, ['asset', 'expense']);
    }

    public static function bySystemKey(string $key): self
    {
        return static::where('system_key', $key)->firstOrFail();
    }
}
