<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'role', 'active'];

    protected $hidden = ['password', 'remember_token', 'google_id', 'facebook_id'];

    /** صلاحيات كل دور على الوحدات. owner و admin لهم كل شيء. */
    public const ROLES = [
        'owner' => ['*'],
        'admin' => ['*'],
        'accountant' => ['sales', 'purchases', 'accounting', 'inventory', 'reports', 'customers', 'suppliers'],
        'sales' => ['sales', 'customers', 'crm', 'inventory.read'],
        'cashier' => ['pos', 'customers'],
        'storekeeper' => ['inventory', 'purchases', 'suppliers'],
        'hr' => ['hr'],
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function can_(string $module): bool
    {
        $perms = self::ROLES[$this->role] ?? [];
        if (in_array('*', $perms)) {
            return true;
        }
        if (in_array($module, $perms)) {
            return true;
        }
        // صلاحية "inventory.read" تسمح بالقراءة فقط
        return str_ends_with($module, '.read') && in_array(str_replace('.read', '', $module), $perms);
    }

    public function permissions(): array
    {
        return self::ROLES[$this->role] ?? [];
    }
}
