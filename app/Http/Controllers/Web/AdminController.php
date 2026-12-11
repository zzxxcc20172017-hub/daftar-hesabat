<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** لوحة مدير المنصة (SaaS): الشركات، الاشتراكات، الباقات. */
class AdminController extends Controller
{
    public function loginForm()
    {
        return view('admin.login');
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (Auth::attempt($d + ['is_super_admin' => true], true)) {
            $r->session()->regenerate();

            return redirect()->route('admin.home');
        }

        return back()->withErrors(['email' => 'بيانات الدخول غير صحيحة.'])->onlyInput('email');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();

        return redirect()->route('admin.login');
    }

    public function home(Request $r)
    {
        $companies = Company::with('plan')->withCount('users')
            ->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('email', 'like', '%'.$r->q.'%'))
            ->latest()->paginate(30)->withQueryString();

        $stats = [
            'companies' => Company::count(),
            'active' => Company::whereDate('subscription_ends_at', '>=', now())->count(),
            'trial' => Company::where('status', 'trial')->whereDate('trial_ends_at', '>=', now())->count(),
            'users' => User::whereNotNull('company_id')->count(),
            'revenue_month' => SubscriptionPayment::whereDate('paid_at', '>=', now()->startOfMonth())->sum('amount'),
            'invoices' => Invoice::withoutGlobalScopes()->count(),
        ];

        return view('admin.home', ['companies' => $companies, 'stats' => $stats, 'plans' => Plan::orderBy('sort')->get()]);
    }

    public function renew(Request $r, Company $company)
    {
        $d = $r->validate([
            'plan_id' => 'required|exists:plans,id',
            'months' => 'required|integer|min:1|max:36',
            'amount' => 'required|numeric|min:0',
            'reference' => 'nullable|string|max:100',
        ]);
        $start = $company->subscription_ends_at && $company->subscription_ends_at->isFuture() ? $company->subscription_ends_at : now();
        $company->update([
            'plan_id' => $d['plan_id'],
            'subscription_ends_at' => $start->copy()->addMonths((int) $d['months'])->toDateString(),
            'status' => 'active',
        ]);
        SubscriptionPayment::create($d + ['company_id' => $company->id, 'paid_at' => now()->toDateString()]);

        return back()->with('ok', "تم تجديد اشتراك {$company->name} حتى {$company->subscription_ends_at->toDateString()}");
    }

    public function toggle(Company $company)
    {
        $company->update(['status' => $company->status === 'suspended' ? ($company->subscription_ends_at ? 'active' : 'trial') : 'suspended']);

        return back()->with('ok', 'تم تحديث حالة الشركة.');
    }

    public function savePlan(Request $r, ?Plan $plan = null)
    {
        $d = $r->validate([
            'name' => 'required|string', 'name_en' => 'nullable|string',
            'price_monthly' => 'required|numeric|min:0', 'price_yearly' => 'required|numeric|min:0',
            'max_users' => 'required|integer|min:1', 'features' => 'nullable|string', 'sort' => 'nullable|integer',
        ]);
        $d['features'] = array_values(array_filter(array_map('trim', explode("\n", $d['features'] ?? ''))));
        $d['active'] = $r->boolean('active');
        $plan ? $plan->update($d) : Plan::create($d);

        return back()->with('ok', 'تم حفظ الباقة.');
    }
}
