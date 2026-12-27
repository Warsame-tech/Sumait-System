
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="{{ csrf_token() }}">

    <title>Login | Dr. Sumait Hospital ERP</title>

    {{-- Tailwind CSS: local development --}}
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

    {{-- Shared ERP CSS --}}
    <link rel="stylesheet" href="{{ asset('css/erp.css') . '?v=' . filemtime(public_path('css/erp.css')) }}">

    {{-- Lucide --}}
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
    </style>
    <script>
        // Signed out: tell other open ERP tabs (see layouts.app) so they reload too. If another tab then
        // signs in, reload here as well: the browser shares that session, so this tab follows it.
        try { localStorage.setItem('erp.auth.user', ''); } catch (error) {}
        window.addEventListener('storage', function (event) {
            if (event.key === 'erp.auth.user' && event.newValue) window.location.reload();
        });
    </script>
    <link rel="icon" type="image/png" href="{{ app(\App\Services\ThemeService::class)->logoUrl() }}">
    <link rel="stylesheet" href="{{ asset('css/brand.css') . '?v=' . filemtime(public_path('css/brand.css')) }}">
    @include('partials.theme')
</head>

<body class="min-h-screen bg-slate-100 antialiased">

<div class="flex min-h-screen">

    {{-- LEFT: HOSPITAL BRANDING --}}
    <section
        class="relative hidden w-1/2 flex-col justify-between
               overflow-hidden bg-[var(--theme-primary)] p-12 text-white lg:flex"
    >

        {{-- Decorative background --}}
        <div class="pointer-events-none absolute -right-32 -top-32
                    h-96 w-96 rounded-full bg-white/5"></div>

        <div class="pointer-events-none absolute -bottom-40 -left-24
                    h-96 w-96 rounded-full bg-[var(--theme-secondary)]/20"></div>

        {{-- Hospital identity --}}
        <div class="relative flex items-center gap-4">

            <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital — SIMAD University" class="hospital-login-logo">

            <div>
                <h1 class="text-2xl font-bold">
                    Dr. Sumait Hospital
                </h1>

                <p class="text-sm text-slate-300">
                    Enterprise Resource Planning System
                </p>
            </div>
        </div>

        {{-- Welcome content --}}
        <div class="relative max-w-xl">

            <div class="mb-8 flex h-20 w-20 items-center
                        justify-center rounded-3xl bg-white/10">

                <i data-lucide="heart-pulse"
                   class="h-12 w-12 text-emerald-300"></i>
            </div>

            <h2 class="text-4xl font-bold leading-tight xl:text-5xl">
                One Hospital.
                <span class="text-emerald-300">One Integrated System.</span>
            </h2>

            <p class="mt-6 text-lg leading-relaxed text-slate-300">
                A secure, centralized platform for managing
                hospital administration, clinical services,
                human resources, inventory, and accounting.
            </p>

            <div class="mt-10 grid grid-cols-2 gap-4">

                <div class="rounded-xl border border-white/10
                            bg-white/5 p-5">

                    <i data-lucide="shield-check"
                       class="mb-3 h-7 w-7 text-emerald-300"></i>

                    <h3 class="font-semibold">Secure Access</h3>

                    <p class="mt-2 text-sm text-slate-300">
                        Controlled employee authentication
                        and permissions.
                    </p>
                </div>

                <div class="rounded-xl border border-white/10
                            bg-white/5 p-5">

                    <i data-lucide="layout-dashboard"
                       class="mb-3 h-7 w-7 text-emerald-300"></i>

                    <h3 class="font-semibold">Unified Workflow</h3>

                    <p class="mt-2 text-sm text-slate-300">
                        Integrated hospital operations
                        and administration.
                    </p>
                </div>

            </div>
        </div>

        <p class="relative text-sm text-slate-400">
            &copy; {{ date('Y') }} Dr. Sumait Hospital.
            All rights reserved.
        </p>
    </section>


    {{-- RIGHT: LOGIN --}}
    <section class="flex w-full items-center justify-center
                    px-5 py-10 sm:px-8 lg:w-1/2">

        <div class="w-full max-w-md">

            {{-- Mobile logo --}}
            <div class="mb-8 text-center lg:hidden">

                <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital — SIMAD University" class="hospital-login-logo mx-auto mb-4">

                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Dr. Sumait Hospital
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Hospital ERP System
                </p>
            </div>

            {{-- Login card --}}
            <div class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-xl shadow-slate-200/60
                        sm:p-10">

                <div class="mb-8">

                    <div class="mb-3 inline-flex items-center gap-2
                                rounded-full bg-emerald-50
                                px-3 py-1.5 text-xs font-semibold
                                text-[color:var(--theme-secondary-ink)]">

                        <i data-lucide="lock-keyhole" class="h-4 w-4"></i>
                        Authorized Staff Portal
                    </div>

                    <h2 class="text-3xl font-bold text-[color:var(--theme-primary-ink)]">
                        Welcome Back
                    </h2>

                    <p class="mt-2 text-sm text-slate-500">
                        Enter your credentials to access your workspace.
                    </p>
                </div>

                {{-- Session message --}}
                @if(session('status'))
                    <div role="status"
                         class="mb-5 rounded-lg border border-emerald-200
                                bg-emerald-50 px-4 py-3 text-sm
                                text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if(session('error'))
                    <div role="alert"
                         class="mb-5 rounded-lg border border-red-200
                                bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ session('error') }}
                    </div>
                @endif

                {{-- General error --}}
                @if($errors->has('auth'))
                    <div role="alert"
                         class="mb-5 rounded-lg border border-red-200
                                bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $errors->first('auth') }}
                    </div>
                @endif

                {{-- Login Form --}}
                <form
                    method="POST"
                    action="{{ route('login.submit') }}"
                    id="loginForm"
                    class="space-y-5"
                >
                    @csrf

                    {{-- Username / Email --}}
                    <div>
                        <label for="login" class="erp-label">
                            Username or Email
                            <span class="erp-required">*</span>
                        </label>

                        <div class="relative">

                            <i data-lucide="user-round"
                               class="pointer-events-none absolute
                                      left-4 top-1/2 h-5 w-5
                                      -translate-y-1/2 text-slate-400"></i>

                            <input
                                id="login"
                                name="login"
                                type="text"
                                value="{{ old('login') }}"
                                required
                                autofocus
                                autocomplete="username"
                                maxlength="150"
                                placeholder="Enter username or email"
                                class="erp-input pl-12
                                       @error('login') is-invalid @enderror"
                            >
                        </div>

                        @error('login')
                        <p class="erp-error" role="alert">
                            {{ $message }}
                        </p>
                        @enderror
                    </div>

                    {{-- Password --}}
                    <div>
                        <label for="password" class="erp-label">
                            Password
                            <span class="erp-required">*</span>
                        </label>

                        <div class="relative">

                            <i data-lucide="lock-keyhole"
                               class="pointer-events-none absolute
                                      left-4 top-1/2 h-5 w-5
                                      -translate-y-1/2 text-slate-400"></i>

                            <input
                                id="password"
                                name="password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter password"
                                class="erp-input pl-12 pr-12
                                       @error('password') is-invalid @enderror"
                            >

                            <button
                                type="button"
                                id="togglePassword"
                                class="absolute right-3 top-1/2
                                       -translate-y-1/2 rounded-lg
                                       p-2 text-slate-500 hover:bg-slate-100"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <i data-lucide="eye" class="h-5 w-5"></i>
                            </button>
                        </div>

                        @error('password')
                        <p class="erp-error" role="alert">
                            {{ $message }}
                        </p>
                        @enderror
                    </div>

                    {{-- Sign In --}}
                    <button
                        type="submit"
                        id="loginButton"
                        class="erp-btn erp-btn-success w-full
                               py-3.5 text-sm"
                    >
                        <i data-lucide="log-in" class="h-5 w-5"></i>

                        <span id="loginButtonText">
                            Sign In
                        </span>
                    </button>
                </form>

                {{-- Security Notice --}}
                <div class="mt-8 flex items-start gap-3
                            rounded-xl bg-slate-50 p-4">

                    <i data-lucide="shield-check"
                       class="mt-0.5 h-5 w-5 shrink-0
                              text-[color:var(--theme-secondary-ink)]"></i>

                    <p class="text-xs leading-relaxed text-slate-500">
                        This system is restricted to authorized
                        Dr. Sumait Hospital personnel. Access
                        permissions are managed by the system administrator.
                    </p>
                </div>

            </div>

            <p class="mt-6 text-center text-xs text-slate-400">
                Dr. Sumait Hospital ERP — Secure Staff Login
            </p>

        </div>
    </section>
</div>

{{-- Shared JavaScript --}}
<script src="{{ asset('js/erp.js') }}"></script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const passwordInput = document.getElementById('password');
        const toggleButton = document.getElementById('togglePassword');
        const form = document.getElementById('loginForm');
        const submitButton = document.getElementById('loginButton');
        const submitText = document.getElementById('loginButtonText');

        if (window.lucide) {
            lucide.createIcons();
        }

        // Password visibility
        toggleButton.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';

            passwordInput.type = isHidden ? 'text' : 'password';

            toggleButton.setAttribute(
                'aria-label',
                isHidden ? 'Hide password' : 'Show password'
            );

            toggleButton.setAttribute(
                'aria-pressed',
                isHidden ? 'true' : 'false'
            );

            toggleButton.innerHTML = isHidden
                ? '<i data-lucide="eye-off" class="h-5 w-5"></i>'
                : '<i data-lucide="eye" class="h-5 w-5"></i>';

            if (window.lucide) {
                lucide.createIcons();
            }
        });

        // Prevent repeated form submissions
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            submitButton.disabled = true;
            submitText.textContent = 'Signing in...';
        });
    });
</script>

</body>
</html>
