<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a login requires a password change, only the change page and logout are reachable.
 * The flag is set by LoginController for users with must_change_password, so it applies to
 * real logins only (sessions created another way are unaffected).
 */
class EnsurePasswordChanged
{
    public const SESSION_KEY = 'erp.password_change_required';

    private const ALLOWED = ['password.change', 'password.change.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()
            && $request->hasSession()
            && $request->session()->get(self::SESSION_KEY)
            && !in_array($request->route()?->getName(), self::ALLOWED, true)) {

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Change your password before continuing.'], 403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
