<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Mandatory first-login / post-reset password change.
 * LoginController redirects here when users.must_change_password is set.
 */
class PasswordChangeController extends Controller
{
    public function show(Request $request): View
    {
        return view('auth.change-password', [
            'required' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'The current password is incorrect.',
            'password.different' => 'The new password must be different from the current password.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ])->save();

        $request->session()->forget(EnsurePasswordChanged::SESSION_KEY);
        $request->session()->regenerate();

        Log::info('Hospital ERP password changed by user', ['user_id' => $user->id]);

        return redirect()->route('dashboards')->with('status', 'Your password has been changed.');
    }
}
