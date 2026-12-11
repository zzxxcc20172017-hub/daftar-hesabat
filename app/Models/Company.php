<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'trial_ends_at' => 'date',
        'subscription_ends_at' => 'date',
        'vat_rate' => 'float',
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    /** الاشتراك فعّال إذا كانت الفترة التجريبية أو الاشتراك المدفوع ساريين. */
    public function isActive(): bool
    {
        if ($this->status === 'suspended') {
            return false;
        }
        $today = now()->startOfDay();
        if ($this->subscription_ends_at && $this->subscription_ends_at->gte($today)) {
            return true;
        }

        return $this->trial_ends_at && $this->trial_ends_at->gte($today);
    }

    public function daysLeft(): int
    {
        $end = $this->subscription_ends_at ?? $this->trial_ends_at;

        return $end ? max(0, (int) now()->startOfDay()->diffInDays($end, false)) : 0;
    }
}
