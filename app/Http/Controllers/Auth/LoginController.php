<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use Throwable;

class LoginController extends Controller
{
    /**
     * Display the ERP login page.
     *
     * Route: login
     */
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate user and initialize dashboards session.
     *
     * Route: login.submit
     */
    public function login(Request $request): RedirectResponse
    {
        /*
        |--------------------------------------------------------------------------
        | 1. VALIDATE LOGIN INPUT
        |--------------------------------------------------------------------------
        */

        $credentials = $request->validate([
            'login' => [
                'required',
                'string',
                'max:255',
            ],
            'password' => [
                'required',
                'string',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | 2. RATE LIMIT LOGIN ATTEMPTS
        |--------------------------------------------------------------------------
        */

        $login = trim($credentials['login']);

        $throttleKey = Str::lower($login)
            . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 3. DETERMINE LOGIN FIELD
        |--------------------------------------------------------------------------
        |
        | Supports username or email.
        |
        */

        $field = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? 'email'
            : 'username';

        try {

            /*
            |--------------------------------------------------------------------------
            | 4. ATTEMPT AUTHENTICATION
            |--------------------------------------------------------------------------
            */

            $authenticated = Auth::attempt([
                $field => $login,
                'password' => $credentials['password'],
                'is_active' => true,
            ], false);

            if (!$authenticated) {

                RateLimiter::hit($throttleKey, 60);

                throw ValidationException::withMessages([
                    'login' => 'Invalid login credentials or inactive account.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | 5. VERIFY AUTHENTICATED USER
            |--------------------------------------------------------------------------
            */

            /** @var User|null $user */
            $user = Auth::user();

            if (!$user || !$user->isActive()) {

                Auth::logout();

                RateLimiter::hit($throttleKey, 60);

                throw ValidationException::withMessages([
                    'login' => 'Your account is not available. Please contact the administrator.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | 6. REGENERATE SESSION
            |--------------------------------------------------------------------------
            |
            | Prevent session fixation after authentication.
            |
            */

            $request->session()->regenerate();

            /*
            |--------------------------------------------------------------------------
            | 7. RESET PREVIOUS DASHBOARD SELECTION
            |--------------------------------------------------------------------------
            |
            | Every new login starts from the user's
            | configured default dashboards.
            |
            | DashboardController@index resolves the
            | eligible dashboards after login.
            |
            */

            $request->session()->forget('active_dashboard_id');

            /*
            |--------------------------------------------------------------------------
            | 8. CLEAR LOGIN RATE LIMIT
            |--------------------------------------------------------------------------
            */

            RateLimiter::clear($throttleKey);

            /*
            |--------------------------------------------------------------------------
            | 9. TRACK SUCCESSFUL LOGIN
            |--------------------------------------------------------------------------
            */

            try {

                $user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => $request->ip(),
                ])->save();

            } catch (Throwable $e) {

                // Login tracking failure must not expose
                // internal database information to users.

                Log::warning(
                    'Hospital ERP last-login tracking failed',
                    [
                        'user_id' => $user->id,
                        'exception' => $e,
                    ]
                );

            }

            /*
            |--------------------------------------------------------------------------
            | 10. HANDLE REQUIRED PASSWORD CHANGE
            |--------------------------------------------------------------------------
            */

            if ($user->must_change_password) {

                if (Route::has('password.change')) {

                    $request->session()->put(
                        \App\Http\Middleware\EnsurePasswordChanged::SESSION_KEY,
                        true
                    );

                    return redirect()
                        ->route('password.change');

                }

                /*
                 * Do not bypass the mandatory password
                 * change requirement.
                 *
                 * Until the password change module exists,
                 * the user cannot proceed to the ERP.
                 */

                Auth::logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

                Log::warning(
                    'Mandatory password change route is missing',
                    [
                        'user_id' => $user->id,
                    ]
                );

                return redirect()
                    ->route('login')
                    ->with(
                        'error',
                        'Your account requires a password change. Please contact the system administrator.'
                    );

            }

            /*
            |--------------------------------------------------------------------------
            | 11. REDIRECT TO DEFAULT DASHBOARD
            |--------------------------------------------------------------------------
            |
            | /dashboards is the common entry route.
            |
            | DashboardController@index determines:
            | - Default assigned dashboards
            | - Active dashboards
            | - Dashboard named route
            |
            | We intentionally do not use redirect()->intended()
            | here, because every new login must begin from
            | the user's default dashboards.
            |
            */

            return redirect()
                ->route('dashboards');

        } catch (ValidationException $e) {

            // Let Laravel display validation errors.
            throw $e;

        } catch (Throwable $e) {

            Log::error(
                'Hospital ERP authentication process failed',
                [
                    'login_field' => $field,
                    'ip' => $request->ip(),
                    'exception' => $e,
                ]
            );

            /*
             * Ensure an unexpected failure does not leave
             * an authenticated session active.
             */

            if (Auth::check()) {

                Auth::logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

            }

            return back()
                ->withInput($request->only('login'))
                ->with(
                    'error',
                    'Unable to sign in at the moment. Please try again.'
                );
        }
    }

    /**
     * Securely sign out the authenticated user.
     *
     * Route: logout
     */
    public function logout(Request $request): RedirectResponse
    {
        /*
        |--------------------------------------------------------------------------
        | 1. CLEAR AUTHENTICATED USER
        |--------------------------------------------------------------------------
        */

        Auth::logout();

        /*
        |--------------------------------------------------------------------------
        | 2. INVALIDATE SESSION
        |--------------------------------------------------------------------------
        |
        | Removes:
        | - Authentication state
        | - Active dashboards selection
        | - Existing session data
        |
        */

        $request->session()->invalidate();

        /*
        |--------------------------------------------------------------------------
        | 3. REGENERATE CSRF TOKEN
        |--------------------------------------------------------------------------
        */

        $request->session()->regenerateToken();

        /*
        |--------------------------------------------------------------------------
        | 4. RETURN TO LOGIN
        |--------------------------------------------------------------------------
        */

        return redirect()
            ->route('login')
            ->with(
                'success',
                'You have signed out successfully.'
            );
    }
}
