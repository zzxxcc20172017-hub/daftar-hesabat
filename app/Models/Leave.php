<?php

namespace App\Models;

class Leave extends TenantModel
{
    protected $casts = ["from_date" => "date:Y-m-d", "to_date" => "date:Y-m-d"];

    protected static function booted(): void
    {
        static::saving(function (Leave $l) {
            $l->days = \Carbon\Carbon::parse($l->from_date)->diffInDays(\Carbon\Carbon::parse($l->to_date)) + 1;
        });
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
