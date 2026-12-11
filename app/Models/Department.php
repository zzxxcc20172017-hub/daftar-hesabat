<?php

namespace App\Models;

class Department extends TenantModel
{
    protected $casts = [];

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
