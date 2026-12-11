<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * الدخول بفيسبوك عبر الخادم (OAuth): التطبيق يفتح صفحة الدخول، فيسبوك يرجع للخادم،
 * والخادم يرجع للتطبيق برمز مؤقت (ticket) يستبدله التطبيق بجلسة.
 * كل الإعداد في .env فقط — لا يحتاج التطبيق إعادة بناء.
 */
class FacebookAuth
{
    public const APP_CALLBACK = 'daftar://auth';

    private function v(): string
    {
        return config('services.facebook.graph_version', 'v21.0');
    }

    public function enabled(): bool
    {
        return (bool) (config('services.facebook.app_id') && config('services.facebook.app_secret'));
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/auth/facebook/callback';
    }

    public function loginUrl(): string
    {
        $state = Str::random(40);
        Cache::put('fb_state:'.$state, true, now()->addMinutes(10));

        return 'https://www.facebook.com/'.$this->v().'/dialog/oauth?'.http_build_query([
            'client_id' => config('services.facebook.app_id'),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'scope' => 'email,public_profile',
            'response_type' => 'code',
        ]);
    }

    /** يرجع بيانات المستخدم من فيسبوك بعد التحقق من state وتبديل code */
    public function profileFromCallback(?string $code, ?string $state): array
    {
        if (! $state || ! Cache::pull('fb_state:'.$state)) {
            throw new RuntimeException('انتهت صلاحية طلب الدخول، حاول مرة أخرى.');
        }
        if (! $code) {
            throw new RuntimeException('تم إلغاء الدخول بفيسبوك.');
        }
        $token = Http::timeout(15)->get('https://graph.facebook.com/'.$this->v().'/oauth/access_token', [
            'client_id' => config('services.facebook.app_id'),
            'client_secret' => config('services.facebook.app_secret'),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ])->json('access_token');
        if (! $token) {
            throw new RuntimeException('تعذّر التحقق من حساب فيسبوك.');
        }
        $me = Http::timeout(15)->get('https://graph.facebook.com/'.$this->v().'/me', [
            'fields' => 'id,name,email,picture.type(large)',
            'access_token' => $token,
        ])->json();
        if (empty($me['id'])) {
            throw new RuntimeException('تعذّر قراءة بيانات حساب فيسبوك.');
        }
        if (empty($me['email'])) {
            throw new RuntimeException('حساب فيسبوك هذا بدون بريد إلكتروني. سجّل بجوجل أو بالبريد.');
        }

        return [
            'provider' => 'facebook',
            'sub' => (string) $me['id'],
            'email' => strtolower($me['email']),
            'name' => $me['name'] ?? null,
            'picture' => $me['picture']['data']['url'] ?? null,
        ];
    }

    /** يحفظ الملف الشخصي برمز مؤقت يستبدله التطبيق */
    public function issueTicket(array $profile): string
    {
        $ticket = Str::random(48);
        Cache::put('social_ticket:'.$ticket, $profile, now()->addMinutes(10));

        return $ticket;
    }

    public function ticketProfile(string $ticket): ?array
    {
        return Cache::get('social_ticket:'.$ticket);
    }

    public function burnTicket(string $ticket): void
    {
        Cache::forget('social_ticket:'.$ticket);
    }
}
