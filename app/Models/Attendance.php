<?php

namespace App\Models;

class Attendance extends TenantModel
{
    protected $casts = ["date" => "date:Y-m-d"];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
