<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\FacebookAuth;
use Illuminate\Http\Request;

/** صفحات وسيطة للدخول بفيسبوك: من التطبيق ← فيسبوك ← الخادم ← التطبيق */
class SocialController extends Controller
{
    public function facebook(FacebookAuth $fb)
    {
        if (! $fb->enabled()) {
            return $this->back(['error' => 'الدخول بفيسبوك غير مفعّل على الخادم بعد.']);
        }

        return redirect()->away($fb->loginUrl());
    }

    public function facebookCallback(Request $r, FacebookAuth $fb)
    {
        try {
            $profile = $fb->profileFromCallback($r->query('code'), $r->query('state'));
        } catch (\Throwable $e) {
            return $this->back(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'تعذّر الدخول بفيسبوك.']);
        }

        return $this->back(['ticket' => $fb->issueTicket($profile)]);
    }

    private function back(array $q)
    {
        return redirect()->away(FacebookAuth::APP_CALLBACK.'?'.http_build_query($q));
    }
}
