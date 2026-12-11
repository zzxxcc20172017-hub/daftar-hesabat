<?php

namespace App\Models;

class Warehouse extends TenantModel
{
    protected $casts = ["is_default" => "boolean"];
}
