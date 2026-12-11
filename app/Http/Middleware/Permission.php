<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** التحقق من صلاحية المستخدم على وحدة. الاستخدام: ->middleware('perm:sales,pos') */
class Permission
{
    public function handle(Request $request, Closure $next, string ...$modules)
    {
        $user = $request->user();
        $read = $request->isMethod('GET');
        foreach ($modules as $m) {
            if ($user->can_($m) || ($read && $user->can_($m.'.read'))) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'ليس لديك صلاحية لهذه العملية.'], 403);
    }
}
