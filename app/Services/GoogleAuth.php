<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** التحقق من رمز جوجل (ID token) القادم من التطبيق عبر خادم جوجل. */
class GoogleAuth
{
    /** @return array{sub:string,email:string,name:?string,picture:?string} */
    public function verify(string $idToken): array
    {
        $allowed = config('services.google.allowed_client_ids', []);
        if (! $allowed) {
            throw ValidationException::withMessages(['google' => 'تسجيل الدخول بجوجل غير مُفعّل على الخادم بعد (GOOGLE_WEB_CLIENT_ID).']);
        }

        try {
            $r = Http::timeout(15)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['google' => 'تعذّر الاتصال بخوادم جوجل، حاول مرة أخرى.']);
        }
        $p = $r->json() ?? [];

        $valid = $r->ok()
            && in_array($p['aud'] ?? null, $allowed, true)
            && in_array($p['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && (int) ($p['exp'] ?? 0) > time()
            && filter_var($p['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ! empty($p['email']) && ! empty($p['sub']);

        if (! $valid) {
            throw ValidationException::withMessages(['google' => 'لم يتم التحقق من حساب جوجل. حاول مرة أخرى.']);
        }

        return [
            'sub' => (string) $p['sub'],
            'email' => strtolower($p['email']),
            'name' => $p['name'] ?? null,
            'picture' => $p['picture'] ?? null,
        ];
    }
}
