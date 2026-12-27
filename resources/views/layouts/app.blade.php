<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <script>
        // Start in the saved sidebar state with transitions off; re-enable them once the page has loaded.
        (function () {
            var root = document.documentElement;
            root.classList.add('erp-preload');
            try {
                if (localStorage.getItem('erp.sidebar.pinned') !== 'true'
                    && localStorage.getItem('erp.sidebar.collapsed') === 'true') {
                    root.classList.add('erp-start-collapsed');
                }
            } catch (error) { /* Storage may be disabled. */ }
            window.addEventListener('load', function () {
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        root.classList.remove('erp-preload', 'erp-start-collapsed');
                    });
                });
            });
        })();
    </script>
    <script>
        // One browser shares one login session. If another tab signs in as a different user (or signs out),
        // reload this tab so it never shows one user's screens while requests run as another.
        (function () {
            var me = @js((string) auth()->id());
            var key = 'erp.auth.user';
            try { localStorage.setItem(key, me); } catch (error) { return; }
            function check() {
                var current = null;
                try { current = localStorage.getItem(key); } catch (error) { return; }
                if (current !== null && current !== me) window.location.reload();
            }
            window.addEventListener('storage', function (event) { if (event.key === key) check(); });
            document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') check(); });
        })();
    </script>
    <meta name="app-timezone" content="{{ config('app.timezone') }}">
    <script src="{{ asset('js/hospital-time.js').'?v='.filemtime(public_path('js/hospital-time.js')) }}"></script>

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        name="csrf-token"
        content="{{ csrf_token() }}"
    >

    <title>
        @yield('title', 'Dashboard') | Dr. Sumait Hospital ERP
    </title>

    @php($pharmacyLocalAssets = request()->routeIs('pharmacy.*', 'inpatient.*', 'nursing.*', 'patients.inpatient-admission.*'))
    {{-- Pharmacy and Inpatient use vendored UI assets; other modules retain their existing assets. --}}
    <script src="{{ $pharmacyLocalAssets ? asset('vendor/pharmacy-ui/tailwind-browser.js') : 'https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4' }}"></script>

    {{-- Lucide Icons --}}
    <script src="{{ $pharmacyLocalAssets ? asset('vendor/pharmacy-ui/lucide.js') : 'https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js' }}"></script>

    {{-- SweetAlert2 --}}
    <script src="{{ $pharmacyLocalAssets ? asset('vendor/pharmacy-ui/sweetalert2.js') : 'https://cdn.jsdelivr.net/npm/sweetalert2@11' }}"></script>

    {{-- Global ERP Styling --}}
    <link
        rel="stylesheet"
        href="{{ asset('css/erp.css') . '?v=' . filemtime(public_path('css/erp.css')) }}"
    >

    @stack('styles')

    <style>
        [x-cloak] {
            display: none !important;
        }

        /* Page load: show the sidebar and content in their final place with no slide-in animation. */
        .erp-preload *, .erp-preload *::before, .erp-preload *::after {
            transition: none !important;
            animation: none !important;
        }
        @media (min-width: 1024px) {
            .erp-preload #erpAppContent { margin-left: 18rem; }
            .erp-preload.erp-start-collapsed #erpAppContent { margin-left: 5rem; }
            .erp-preload.erp-start-collapsed aside.erp-themed-sidebar { width: 5rem; }
        }
        @media (max-width: 1023px) {
            .erp-preload aside.erp-themed-sidebar { transform: translateX(-100%); }
        }

        html,
        body {
            margin: 0;
            max-width: 100%;
            overflow-x: hidden;
        }
    </style>
    <link rel="icon" type="image/png" href="{{ app(\App\Services\ThemeService::class)->logoUrl() }}">
    <link rel="stylesheet" href="{{ asset('css/brand.css') . '?v=' . filemtime(public_path('css/brand.css')) }}">
    @include('partials.theme')
</head>

<body class="bg-slate-100 text-slate-800 antialiased">

<div
    x-data="{
        sidebarCollapsed: false,
        sidebarPinned: false,
        mobileSidebar: false,

        init() {
            try {
                this.sidebarPinned = localStorage.getItem('erp.sidebar.pinned') === 'true';
                this.sidebarCollapsed = !this.sidebarPinned && localStorage.getItem('erp.sidebar.collapsed') === 'true';
            } catch (error) { /* Storage may be disabled; the controls still work. */ }
            this.$watch('sidebarCollapsed', value => {
                try { localStorage.setItem('erp.sidebar.collapsed', String(value)); } catch (error) {}
            });
        },

        setSidebarPinned(value) {
            this.sidebarPinned = value;
            if (value) this.sidebarCollapsed = false;
            try { localStorage.setItem('erp.sidebar.pinned', String(value)); } catch (error) {}
        },

        toggleSidebar() {
            if (window.innerWidth < 1024) {
                this.mobileSidebar = !this.mobileSidebar;
            } else if (!this.sidebarPinned) {
                this.sidebarCollapsed = !this.sidebarCollapsed;
            }
        },

        closeMobileSidebar() {
            this.mobileSidebar = false;
        }
    }"

    @resize.window="
        if (window.innerWidth >= 1024) {
            mobileSidebar = false;
        }
    "

    @keydown.escape.window="closeMobileSidebar()"

    id="erpAppShell"
    class="min-h-screen w-full min-w-0"
>

    {{-- Mobile overlay already exists in sidebar partial --}}

    {{-- Shared Dynamic Sidebar --}}
    @include('partials.sidebar')

    {{-- Main Application Area --}}
    <div
        id="erpAppContent"
        class="min-h-screen min-w-0 flex flex-col
               transition-[margin] duration-300"

        :class="
            sidebarCollapsed
                ? 'lg:ml-20'
                : 'lg:ml-72'
        "
    >

        {{-- Shared Header --}}
        @include('partials.header')

        {{-- Main Page Content --}}
        <main class="min-w-0 w-full flex-1 p-4 md:p-6">

            @hasSection('page_heading')
                <div class="mb-6">

                    <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                        @yield('page_heading')
                    </h1>

                    @hasSection('page_description')
                        <p class="mt-1 text-sm text-slate-500">
                            @yield('page_description')
                        </p>
                    @endif

                </div>
            @endif

            @hasSection('page_actions')
                <div class="mb-5 flex flex-wrap
                            items-center justify-end gap-3">

                    @yield('page_actions')

                </div>
            @endif

            @yield('content')

        </main>

        {{-- Application Footer --}}
        <footer
            class="px-6 py-4 text-center
                   text-xs text-slate-400"
        >
            &copy; {{ date('Y') }} Dr. Sumait Hospital.
            All rights reserved.
        </footer>

    </div>
</div>

{{-- Alpine Collapse Plugin --}}
<script
    defer
    src="{{ $pharmacyLocalAssets ? asset('vendor/pharmacy-ui/alpine-collapse.js') : 'https://cdn.jsdelivr.net/npm/@alpinejs/collapse@3.x.x/dist/cdn.min.js' }}"
></script>

{{-- Alpine.js --}}
<script
    defer
    src="{{ $pharmacyLocalAssets ? asset('vendor/pharmacy-ui/alpine.js') : 'https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js' }}"
></script>

{{-- Shared ERP JavaScript --}}
<script
    defer
    src="{{ asset('js/erp.js') }}"
></script>

{{-- Initialize Icons --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) {
            window.lucide.createIcons();
        }
    });
</script>

@stack('scripts')
<script src="{{ asset('js/hospital-clock.js').'?v='.filemtime(public_path('js/hospital-clock.js')) }}" defer></script>

{{-- Last stylesheet keeps all document printouts independent of sidebar/screen widths. --}}
<link rel="stylesheet" href="{{ asset('css/print.css') }}" media="print">
<link rel="stylesheet" href="{{ asset('css/document-preview.css') }}" media="screen">

</body>
</html>
