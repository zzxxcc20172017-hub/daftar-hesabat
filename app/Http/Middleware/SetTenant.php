<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** يربط الطلب بشركة المستخدم، ويمنع الكتابة إذا انتهى الاشتراك. */
class SetTenant
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $user->active) {
            return response()->json(['message' => 'الحساب موقوف.'], 403);
        }
        $company = $user->company;
        if (! $company) {
            return response()->json(['message' => 'المستخدم غير مرتبط بشركة.'], 403);
        }
        app(Tenant::class)->set($company);

        $readOnly = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS']);
        $allowed = $request->is('api/auth/*') || $request->is('api/settings/subscription*');
        if (! $company->isActive() && ! $readOnly && ! $allowed) {
            return response()->json([
                'message' => 'انتهت صلاحية الاشتراك. جدّد الاشتراك لمتابعة الإضافة والتعديل.',
                'code' => 'subscription_expired',
            ], 402);
        }

        return $next($request);
    }
}
