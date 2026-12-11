<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** الأساس لكل نماذج بيانات الشركات. */
abstract class TenantModel extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];
}
