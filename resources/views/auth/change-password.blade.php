<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Change Password | Dr. Sumait Hospital ERP</title>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <link rel="stylesheet" href="{{ asset('css/erp.css') . '?v=' . filemtime(public_path('css/erp.css')) }}">
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <link rel="icon" type="image/png" href="{{ app(\App\Services\ThemeService::class)->logoUrl() }}">
    <link rel="stylesheet" href="{{ asset('css/brand.css') . '?v=' . filemtime(public_path('css/brand.css')) }}">
    @include('partials.theme')
    <script>try { localStorage.setItem('erp.auth.user', @js((string) auth()->id())); } catch (error) {}</script>
</head>
<body class="min-h-screen bg-slate-100 antialiased">
<main class="flex min-h-screen items-center justify-center px-5 py-10">
    <div class="w-full max-w-md">
        <div class="mb-6 text-center">
            <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital — SIMAD University" class="hospital-login-logo mx-auto">
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-7 shadow-xl shadow-slate-200/60 sm:p-10">
            <div class="mb-6">
                <div class="mb-3 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-[color:var(--theme-secondary-ink)]">
                    <i data-lucide="key-round" class="h-4 w-4"></i>
                    Signed in as {{ auth()->user()->username }}
                </div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Change Your Password</h1>
                <p class="mt-2 text-sm text-slate-500">
                    @if($required)
                        Your account needs a new password before you can continue. Choose a password only you know.
                    @else
                        Choose a new password for your account.
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('password.change.update') }}" id="passwordForm" class="space-y-5" novalidate>
                @csrf
                @method('PUT')

                @foreach([
                    ['current_password', 'Current password', 'current-password', 'The password you just signed in with'],
                    ['password', 'New password', 'new-password', 'At least 12 characters'],
                    ['password_confirmation', 'Confirm new password', 'new-password', 'Type the new password again'],
                ] as [$name, $label, $autocomplete, $placeholder])
                    <div>
                        <label for="{{ $name }}" class="erp-label">{{ $label }} <span class="erp-required">*</span></label>
                        <div class="relative">
                            <i data-lucide="lock-keyhole" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400"></i>
                            <input id="{{ $name }}" name="{{ $name }}" type="password" required maxlength="128"
                                   autocomplete="{{ $autocomplete }}" placeholder="{{ $placeholder }}"
                                   @if($loop->first) autofocus @endif
                                   class="erp-input pl-12 pr-12 @error($name) is-invalid @enderror">
                            <button type="button" data-toggle="{{ $name }}" aria-label="Show password" aria-pressed="false"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-2 text-slate-500 hover:bg-slate-100">
                                <i data-lucide="eye" class="h-5 w-5"></i>
                            </button>
                        </div>
                        @error($name)
                            <p class="erp-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <button type="submit" id="passwordButton" class="erp-btn erp-btn-success w-full py-3.5 text-sm">
                    <i data-lucide="check" class="h-5 w-5"></i>
                    <span id="passwordButtonText">Save New Password</span>
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" class="text-sm font-semibold text-slate-500 hover:text-slate-700">Sign out</button>
            </form>
        </div>
    </div>
</main>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.lucide) lucide.createIcons();
    document.querySelectorAll('[data-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = document.getElementById(button.dataset.toggle);
            const hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            button.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
            button.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            button.innerHTML = '<i data-lucide="' + (hidden ? 'eye-off' : 'eye') + '" class="h-5 w-5"></i>';
            if (window.lucide) lucide.createIcons();
        });
    });
    const form = document.getElementById('passwordForm');
    form.addEventListener('submit', function (event) {
        if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
        form.dataset.submitting = 'true';
        document.getElementById('passwordButton').disabled = true;
        document.getElementById('passwordButtonText').textContent = 'Saving...';
    });
});
</script>
</body>
</html>
