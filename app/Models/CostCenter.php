<?php

namespace App\Models;

class CostCenter extends TenantModel
{
    protected $casts = ["active" => "boolean"];
}
