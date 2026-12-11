<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * عزل البيانات بين الشركات: كل استعلام يُقيَّد تلقائياً بشركة المستخدم الحالي،
 * وكل سجل جديد يأخذ company_id تلقائياً.
 */
trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $cid = app(Tenant::class)->id();
            if ($cid) {
                $builder->where($builder->getModel()->getTable().'.company_id', $cid);
            }
        });

        static::creating(function ($model) {
            if (! $model->company_id) {
                $model->company_id = app(Tenant::class)->id();
            }
        });
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
