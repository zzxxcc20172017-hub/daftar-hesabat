<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ResetCodeMail;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\CompanySetup;
use App\Services\GoogleAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const RESET_MINUTES = 15;

    private const RESET_MAX_ATTEMPTS = 5;

    /** إعدادات عامة يحتاجها التطبيق قبل الدخول (معرّف جوجل، اسم النظام) */
    public function config()
    {
        return [
            'app_name' => config('app.name'),
            'google_enabled' => (bool) config('services.google.allowed_client_ids'),
            'google_web_client_id' => config('services.google.web_client_id'),
            'google_ios_client_id' => config('services.google.ios_client_id'),
            'facebook_enabled' => app(\App\Services\FacebookAuth::class)->enabled(),
            'facebook_login_url' => rtrim(config('app.url'), '/').'/auth/facebook',
            'trial_days' => (int) config('app.trial_days', 14),
        ];
    }

    /** تسجيل شركة جديدة + مالكها، مع فترة تجريبية */
    public function register(Request $r, CompanySetup $setup)
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate([
            'company_name' => 'required|string|max:190',
            'activity' => 'nullable|string|max:120',
            'vat_number' => 'nullable|digits:15',
            'name' => 'required|string|max:190',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8',
            'device' => 'nullable|string|max:100',
        ], [
            'email.unique' => 'هذا البريد مسجّل مسبقاً. سجّل الدخول، أو استخدم "نسيت كلمة المرور".',
        ]);

        $user = $this->createCompanyWithOwner($setup, $d, $d['password']);

        return response()->json($this->session($user, $d['device'] ?? 'app'), 201);
    }

    public function login(Request $r)
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate(['email' => 'required|email', 'password' => 'required', 'device' => 'nullable|string|max:100']);
        $user = User::where('email', $d['email'])->first();
        if (! $user || ! Hash::check($d['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'البريد أو كلمة المرور غير صحيحة.']);
        }
        $this->ensureCanUseApp($user);

        return $this->session($user, $d['device'] ?? 'app');
    }

    /**
     * الدخول بجوجل: يتحقق من رمز جوجل، ثم:
     * - مستخدم موجود بنفس البريد ← دخول مباشر (ويُربط الحساب بجوجل)
     * - مستخدم جديد ← يحتاج اسم المنشأة لإنشاء حساب (يرجع 422 بالرمز company_required)
     */
    public function google(Request $r, GoogleAuth $google, CompanySetup $setup)
    {
        $d = $r->validate($this->socialRules() + ['id_token' => 'required|string']);

        return $this->socialLogin($google->verify($d['id_token']) + ['provider' => 'google'], $d, $setup);
    }

    /** الدخول بفيسبوك: التطبيق يرسل الرمز المؤقت الذي رجع من صفحة فيسبوك */
    public function social(Request $r, \App\Services\FacebookAuth $fb, CompanySetup $setup)
    {
        $d = $r->validate($this->socialRules() + ['ticket' => 'required|string']);
        $profile = $fb->ticketProfile($d['ticket']);
        if (! $profile) {
            throw ValidationException::withMessages(['ticket' => 'انتهت صلاحية الدخول، اضغط الزر مرة أخرى.']);
        }
        $res = $this->socialLogin($profile, $d, $setup);
        if ($res->getStatusCode() < 300) {
            $fb->burnTicket($d['ticket']); // يُستخدم مرة واحدة
        }

        return $res;
    }

    private function socialRules(): array
    {
        return [
            'company_name' => 'nullable|string|max:190',
            'activity' => 'nullable|string|max:120',
            'vat_number' => 'nullable|digits:15',
            'phone' => 'nullable|string|max:30',
            'device' => 'nullable|string|max:100',
        ];
    }

    /**
     * منطق موحّد لجوجل وفيسبوك:
     * - مستخدم موجود (بالمعرّف أو بنفس البريد) ← دخول مباشر ويُربط الحساب
     * - مستخدم جديد ← يحتاج اسم المنشأة (422 بالرمز company_required)
     */
    private function socialLogin(array $g, array $d, CompanySetup $setup)
    {
        $col = $g['provider'] === 'facebook' ? 'facebook_id' : 'google_id';
        $user = User::where($col, $g['sub'])->first() ?? User::where('email', $g['email'])->first();

        if ($user) {
            $this->ensureCanUseApp($user);
            $user->forceFill([$col => $g['sub'], 'avatar_url' => $user->avatar_url ?? $g['picture'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();

            return response()->json($this->session($user, $d['device'] ?? $g['provider']));
        }

        if (empty($d['company_name'])) {
            return response()->json([
                'message' => 'لا يوجد حساب بهذا البريد بعد. أدخل اسم المنشأة لإنشاء حساب جديد.',
                'code' => 'company_required',
                'email' => $g['email'],
                'name' => $g['name'],
            ], 422);
        }

        $user = $this->createCompanyWithOwner($setup, $d + ['name' => $g['name'] ?? $g['email'], 'email' => $g['email']], Str::random(40), $g);

        return response()->json($this->session($user, $d['device'] ?? $g['provider']), 201);
    }

    /** نسيت كلمة المرور: يرسل رمزاً من 6 أرقام إلى البريد */
    public function forgot(Request $r)
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate(['email' => 'required|email']);
        $user = User::where('email', $d['email'])->first();

        // نفس الرد سواء وُجد البريد أم لا، حتى لا يُكشف من لديه حساب
        $reply = ['ok' => true, 'message' => 'إذا كان البريد مسجّلاً فستصلك رسالة فيها رمز الاستعادة خلال دقيقة.', 'minutes' => self::RESET_MINUTES];
        if (! $user) {
            return $reply;
        }

        $code = (string) random_int(100000, 999999);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($code).'|0', 'created_at' => now()]
        );

        try {
            Mail::to($user->email)->send(new ResetCodeMail($code, $user->name, self::RESET_MINUTES));
        } catch (\Throwable $e) {
            Log::error('reset mail failed: '.$e->getMessage());

            return response()->json(['message' => 'تعذّر إرسال البريد الآن. تأكد من إعدادات البريد في الخادم وحاول لاحقاً.'], 503);
        }

        return $reply;
    }

    /** تعيين كلمة مرور جديدة بالرمز المرسل بالبريد */
    public function reset(Request $r)
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6',
            'password' => 'required|string|min:8',
            'device' => 'nullable|string|max:100',
        ]);

        $row = DB::table('password_reset_tokens')->where('email', $d['email'])->first();
        $bad = fn ($msg = 'الرمز غير صحيح.') => ValidationException::withMessages(['code' => $msg]);
        if (! $row) {
            throw $bad('اطلب رمزاً جديداً.');
        }
        [$hash, $attempts] = array_pad(explode('|', $row->token), 2, 0);
        if (now()->diffInMinutes($row->created_at, true) > self::RESET_MINUTES) {
            DB::table('password_reset_tokens')->where('email', $d['email'])->delete();
            throw $bad('انتهت صلاحية الرمز، اطلب رمزاً جديداً.');
        }
        if ((int) $attempts >= self::RESET_MAX_ATTEMPTS) {
            DB::table('password_reset_tokens')->where('email', $d['email'])->delete();
            throw $bad('محاولات كثيرة خاطئة، اطلب رمزاً جديداً.');
        }
        if (! Hash::check($d['code'], $hash)) {
            DB::table('password_reset_tokens')->where('email', $d['email'])->update(['token' => $hash.'|'.((int) $attempts + 1)]);
            throw $bad();
        }

        $user = User::where('email', $d['email'])->firstOrFail();
        $user->forceFill(['password' => $d['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        $user->tokens()->delete(); // تسجيل الخروج من كل الأجهزة
        DB::table('password_reset_tokens')->where('email', $d['email'])->delete();
        $this->ensureCanUseApp($user);

        return $this->session($user, $d['device'] ?? 'app');
    }

    public function me(Request $r)
    {
        return $this->profile($r->user());
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()?->delete();

        return ['ok' => true];
    }

    public function changePassword(Request $r)
    {
        $d = $r->validate(['current_password' => 'required', 'password' => 'required|min:8']);
        if (! Hash::check($d['current_password'], $r->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }
        $r->user()->update(['password' => $d['password']]);

        return ['ok' => true];
    }

    private function createCompanyWithOwner(CompanySetup $setup, array $d, string $password, ?array $google = null): User
    {
        return DB::transaction(function () use ($setup, $d, $password, $google) {
            $company = Company::create([
                'name' => $d['company_name'],
                'activity' => $d['activity'] ?? null,
                'vat_number' => $d['vat_number'] ?? null,
                'phone' => $d['phone'] ?? null,
                'email' => $d['email'],
                'plan_id' => Plan::where('active', true)->orderBy('sort')->value('id'),
                'trial_ends_at' => now()->addDays((int) config('app.trial_days', 14))->toDateString(),
                'status' => 'trial',
            ]);
            $setup->run($company);

            $user = new User([
                'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?? null,
                'password' => $password, 'role' => 'owner',
            ]);
            $user->company_id = $company->id;
            if ($google) {
                $user->{($google['provider'] ?? 'google') === 'facebook' ? 'facebook_id' : 'google_id'} = $google['sub'];
                $user->avatar_url = $google['picture'];
                $user->email_verified_at = now();
            }
            $user->save();

            return $user;
        });
    }

    private function ensureCanUseApp(User $user): void
    {
        if (! $user->active) {
            throw ValidationException::withMessages(['email' => 'هذا المستخدم موقوف. تواصل مع مدير المنشأة.']);
        }
        if (! $user->company_id) {
            throw ValidationException::withMessages(['email' => 'هذا حساب مدير المنصة؛ ادخل من لوحة /admin على الموقع.']);
        }
    }

    private function session(User $user, string $device): array
    {
        return ['token' => $user->createToken($device)->plainTextToken] + $this->profile($user);
    }

    private function profile(User $user): array
    {
        $c = $user->company()->with('plan')->first();

        return [
            'user' => $user->only(['id', 'name', 'email', 'phone', 'role', 'avatar_url']) + ['google_linked' => (bool) $user->google_id, 'facebook_linked' => (bool) $user->facebook_id],
            'permissions' => $user->permissions(),
            'company' => $c ? $c->only(['id', 'name', 'name_en', 'vat_number', 'cr_number', 'currency', 'vat_rate', 'city', 'address', 'phone', 'status']) + [
                'plan' => $c->plan?->name,
                'active' => $c->isActive(),
                'days_left' => $c->daysLeft(),
            ] : null,
        ];
    }
}
