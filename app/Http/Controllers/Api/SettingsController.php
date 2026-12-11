<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** إعدادات الشركة، المستخدمون والصلاحيات، الاشتراك */
class SettingsController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless(in_array($r->user()->role, ['owner', 'admin']), 403, 'هذه الإعدادات للمالك والمدير فقط.');
    }

    public function company()
    {
        return app(Tenant::class)->company()->load('plan');
    }

    public function updateCompany(Request $r)
    {
        $this->admin($r);
        $c = app(Tenant::class)->company();
        $c->update($r->validate([
            'name' => 'sometimes|required|string|max:190',
            'name_en' => 'nullable|string|max:190',
            'activity' => 'nullable|string|max:120',
            'vat_number' => 'nullable|digits:15',
            'cr_number' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'city' => 'nullable|string|max:80',
            'address' => 'nullable|string|max:250',
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'invoice_footer' => 'nullable|string|max:1000',
        ]));

        return $c->fresh('plan');
    }

    public function uploadLogo(Request $r)
    {
        $this->admin($r);
        $r->validate(['logo' => 'required|image|max:1024']);
        $c = app(Tenant::class)->company();
        $path = $r->file('logo')->store('logos/'.$c->id, 'public');
        $c->update(['logo_path' => $path]);

        return $c;
    }

    public function users(Request $r)
    {
        $this->admin($r);

        return User::where('company_id', $r->user()->company_id)->orderBy('id')->get(['id', 'name', 'email', 'phone', 'role', 'active', 'created_at']);
    }

    public function storeUser(Request $r)
    {
        $this->admin($r);
        $c = app(Tenant::class)->company()->load('plan');
        $count = User::where('company_id', $c->id)->count();
        abort_if($c->plan && $count >= $c->plan->max_users, 422, "باقتك تسمح بـ {$c->plan->max_users} مستخدمين. رقِّ الباقة لإضافة المزيد.");

        $d = $r->validate([
            'name' => 'required|string|max:190',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8',
            'role' => ['required', Rule::in(array_diff(array_keys(User::ROLES), ['owner']))],
        ]);
        $u = new User($d);
        $u->company_id = $c->id;
        $u->save();

        return response()->json($u->only(['id', 'name', 'email', 'phone', 'role', 'active']), 201);
    }

    public function updateUser(Request $r, int $id)
    {
        $this->admin($r);
        $u = User::where('company_id', $r->user()->company_id)->findOrFail($id);
        $d = $r->validate([
            'name' => 'sometimes|required|string|max:190',
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($u->id)],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:8',
            'role' => ['sometimes', Rule::in(array_diff(array_keys(User::ROLES), ['owner']))],
            'active' => 'boolean',
        ]);
        if ($u->role === 'owner') {
            unset($d['role'], $d['active']);
        }
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $u->update($d);

        return $u->only(['id', 'name', 'email', 'phone', 'role', 'active']);
    }

    public function deleteUser(Request $r, int $id)
    {
        $this->admin($r);
        $u = User::where('company_id', $r->user()->company_id)->findOrFail($id);
        abort_if($u->role === 'owner' || $u->id === $r->user()->id, 422, 'لا يمكن حذف هذا المستخدم.');
        $u->tokens()->delete();
        $u->delete();

        return ['ok' => true];
    }

    public function subscription()
    {
        $c = app(Tenant::class)->company()->load('plan');

        return [
            'status' => $c->status,
            'active' => $c->isActive(),
            'plan' => $c->plan,
            'trial_ends_at' => $c->trial_ends_at?->toDateString(),
            'subscription_ends_at' => $c->subscription_ends_at?->toDateString(),
            'days_left' => $c->daysLeft(),
            'plans' => Plan::where('active', true)->orderBy('sort')->get(),
            'contact' => config('app.sales_whatsapp'),
        ];
    }

    public function roles()
    {
        return collect(User::ROLES)->map(fn ($p, $k) => ['key' => $k, 'permissions' => $p])->values();
    }
}
