<?php

namespace App\Support;

use App\Models\Company;

/** يحمل الشركة الحالية لكل طلب، ويستخدمه BelongsToCompany لعزل البيانات. */
class Tenant
{
    private ?Company $company = null;

    public function set(?Company $company): void
    {
        $this->company = $company;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }
}
