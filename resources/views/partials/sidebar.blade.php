{{--
|--------------------------------------------------------------------------
| DR. SUMAIT HOSPITAL ERP - DYNAMIC SIDEBAR
|--------------------------------------------------------------------------
|
| Layout      : layouts.app
| Framework   : Laravel Blade + Tailwind CSS + Alpine.js
| Theme       : Sidebar var(--theme-secondary) / Active var(--theme-secondary)
|
| Features:
| - Active dashboards navigation
| - Dashboard-specific menus
| - Group-based submenu permissions
| - Database-driven navigation
| - Single-open accordion behavior
| - Desktop collapsed sidebar
| - Mobile responsive navigation
| - No navigation confirmation popups
|
| Required layout variables:
| - $activeDashboard
| - $sidebarMenus
| - $activeMenuId
|
|--------------------------------------------------------------------------
--}}

@php
    $selectedDashboard = $activeDashboard ?? null;

    $navigationMenus = $sidebarMenus ?? collect();

    $currentActiveMenuId = $activeMenuId ?? null;

    $dashboardRouteName =
        $selectedDashboard?->route_name;

    $hasDashboardRoute =
        !empty($dashboardRouteName)
        && \Illuminate\Support\Facades\Route::has(
            $dashboardRouteName
        );

    $dashboardUrl = $hasDashboardRoute
        ? route($dashboardRouteName)
        : (
            \Illuminate\Support\Facades\Route::has('dashboards')
                ? route('dashboards')
                : '#'
        );

    $isDashboardActive =
        $hasDashboardRoute
        && request()->routeIs($dashboardRouteName);
@endphp


{{-- ==========================================================
     MOBILE OVERLAY
=========================================================== --}}

<div
    x-show="mobileSidebar"
    x-transition.opacity
    x-cloak
    @click="mobileSidebar = false"
    class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden"
    aria-hidden="true"
></div>


{{-- ==========================================================
     SIDEBAR CONTAINER
=========================================================== --}}

<aside
    class="fixed inset-y-0 left-0 z-50 flex
           w-72 flex-col erp-themed-sidebar
           border-r border-current/10
           shadow-xl transition-all duration-300
           ease-in-out lg:z-40"

    :class="{
        'translate-x-0': mobileSidebar,
        '-translate-x-full lg:translate-x-0': !mobileSidebar,
        'lg:w-20': sidebarCollapsed,
        'lg:w-72': !sidebarCollapsed
    }"

    x-data="{
        {{-- Menus start closed on a plain load or refresh. After a submenu click, that menu stays open on the next page
             (a one-time sessionStorage hand-off, consumed here, so a later refresh closes it again). --}}
        openMenu: (() => {
            let kept = null;
            try { kept = sessionStorage.getItem('erp.sidebar.keepOpen'); sessionStorage.removeItem('erp.sidebar.keepOpen'); } catch (e) {}
            const current = @js($currentActiveMenuId ? (int) $currentActiveMenuId : null);
            return current !== null && kept === String(current) ? current : null;
        })(),
        alwaysOpenMenus: @js($navigationMenus->where('is_auto_open', true)->pluck('id')->values()),

        isMenuOpen(menuId) {
            return this.alwaysOpenMenus.includes(menuId) || this.openMenu === menuId;
        },

        toggleMenu(menuId) {
            if (this.alwaysOpenMenus.includes(menuId)) return;
            this.openMenu =
                this.openMenu === menuId
                    ? null
                    : menuId;
        }
    }"

    aria-label="Hospital ERP Sidebar"
>


    {{-- ======================================================
         SIDEBAR BRAND
    ======================================================= --}}

    <div
        class="flex min-h-16 shrink-0 items-center
               justify-between gap-2 border-b
               border-current/10 px-4 py-3"
    >

        <a
            href="{{ $dashboardUrl }}"
            class="flex min-w-0 flex-1 items-center justify-center"
            title="Dr. Sumait Hospital ERP"
            @click="mobileSidebar = false"
        >

            <div class="hospital-sidebar-brand" :class="(sidebarCollapsed && !mobileSidebar) ? 'is-collapsed' : ''">
                <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->sidebarLogoUrl() }}" alt="Dr. Sumait Hospital — SIMAD University" class="hospital-brand-logo">
                <p x-show="!sidebarCollapsed || mobileSidebar" x-cloak class="mt-2 text-center text-xs font-medium tracking-wide text-white">ERP Management System</p>
            </div>
        </a>


        {{-- Mobile Close Button --}}
        <button
            type="button"
            @click="mobileSidebar = false"
            class="flex h-9 w-9 items-center
                   justify-center rounded-lg
                   text-slate-300 transition
                   hover:bg-current/10 hover:text-white
                   lg:hidden"
            aria-label="Close sidebar"
        >
            <i data-lucide="x"
               class="h-5 w-5"></i>
        </button>

    </div>


    {{-- ======================================================
         NAVIGATION AREA
    ======================================================= --}}

    <nav
        class="erp-sidebar-scroll flex-1
               space-y-2 overflow-y-auto
               overflow-x-hidden px-3 py-5"
        aria-label="Main Navigation"
    >


        {{-- ==================================================
             ACTIVE DASHBOARD LINK
        =================================================== --}}

        <div class="mb-5">

{{--            <p--}}
{{--                x-show="!sidebarCollapsed || mobileSidebar"--}}
{{--                x-cloak--}}
{{--                class="mb-2 px-3 text-[10px]--}}
{{--                       font-bold uppercase tracking-[0.18em]--}}
{{--                       text-slate-400"--}}
{{--            >--}}
{{--                Workspace--}}
{{--            </p>--}}

            <a
                href="{{ $dashboardUrl }}"
                @click="mobileSidebar = false"
                title="{{ $selectedDashboard?->name ?? 'My Dashboard' }}"
                @if($isDashboardActive)
                    aria-current="page"
                @endif
                class="group flex min-h-11 items-center gap-3
                       rounded-xl px-3 py-3 text-base
                       font-normal transition"

                :class="{
                    'justify-center': sidebarCollapsed && !mobileSidebar
                }"

                @class([
                    'erp-sidebar-active shadow-sm' => $isDashboardActive,
                    'text-slate-200 hover:bg-current/10 hover:text-white'
                        => !$isDashboardActive,
                ])
            >

                <i
                    data-lucide="{{ $selectedDashboard?->icon ?: 'layout-dashboards' }}"
                    class="h-5 w-5 shrink-0"
                ></i>

                <span
                    x-show="!sidebarCollapsed || mobileSidebar"
                    x-cloak
                    class="min-w-0 truncate"
                >
                    {{ $selectedDashboard?->name ?? 'My Dashboard' }}
                </span>

            </a>

        </div>


        {{-- ==================================================
             DASHBOARD-SPECIFIC MANAGEMENT MENUS
        =================================================== --}}

        @if($navigationMenus->isNotEmpty())

{{--            <div class="mb-2">--}}

{{--                <p--}}
{{--                    x-show="!sidebarCollapsed || mobileSidebar"--}}
{{--                    x-cloak--}}
{{--                    class="px-3 text-[10px] font-bold--}}
{{--                           uppercase tracking-[0.18em]--}}
{{--                           text-slate-400"--}}
{{--                >--}}
{{--                    Navigation--}}
{{--                </p>--}}

{{--            </div>--}}


            @foreach($navigationMenus as $menu)

                @php
                    $isCurrentMenu =
                        (int) $currentActiveMenuId
                        === (int) $menu->id;
                @endphp

                <div
                    class="space-y-1"
                    wire:key="erp-sidebar-menu-{{ $menu->id }}"
                >

                    {{-- Parent Menu Button --}}
                    <button
                        type="button"

                        @click="
                            if (sidebarCollapsed && !mobileSidebar) {
                                sidebarCollapsed = false;
                            }

                            toggleMenu({{ (int) $menu->id }});
                        "

                        :aria-expanded="(
                            isMenuOpen({{ (int) $menu->id }})
                        ).toString()"

                        aria-controls="erp-submenu-{{ $menu->id }}"

                        title="{{ $menu->name }}"

                        class="group flex min-h-11 w-full
                               items-center gap-3 rounded-xl
                               px-3 py-3 text-left
                               text-sm font-medium
                               transition-all duration-200"

                        :class="{
                            'justify-center':
                                sidebarCollapsed && !mobileSidebar,

                            'bg-current/10':
                                isMenuOpen({{ (int) $menu->id }}),

                            'erp-sidebar-current':
                                @js($isCurrentMenu) && !isMenuOpen({{ (int) $menu->id }}),

                            'text-slate-200 hover:bg-current/10 hover:text-white':
                                !isMenuOpen({{ (int) $menu->id }})
                        }"
                    >

                        {{-- Menu Icon --}}
                        <i
                            data-lucide="{{ $menu->icon ?: 'folder' }}"
                            class="h-5 w-5 shrink-0"
                        ></i>


                        {{-- Menu Label --}}
                        <span
                            x-show="!sidebarCollapsed || mobileSidebar"
                            x-cloak
                            class="min-w-0 flex-1 truncate"
                        >
                            {{ $menu->name }}
                        </span>


                        {{-- Accordion Arrow --}}
                        <i
                            data-lucide="chevron-down"
                            x-show="!sidebarCollapsed || mobileSidebar"
                            x-cloak
                            class="h-4 w-4 shrink-0
                                   transition-transform duration-200"

                            :class="{
                                'rotate-180':
                                    isMenuOpen({{ (int) $menu->id }})
                            }"
                        ></i>

                    </button>


                    {{-- ==================================================
                         SUBMENU ACCORDION
                    =================================================== --}}

                    <div
                        id="erp-submenu-{{ $menu->id }}"

                        x-show="
                            isMenuOpen({{ (int) $menu->id }})
                            && (!sidebarCollapsed || mobileSidebar)
                        "

                        x-collapse
                        x-cloak

                        class="overflow-hidden"
                    >

                        <div
                            class="ml-5 space-y-1
                                   border-l border-current/20
                                   py-1 pl-4"
                        >

                            @foreach($menu->submenus as $submenu)

                                @php
                                    $submenuIsActive =
                                        request()->routeIs(
                                            $submenu->route_name
                                        );
                                @endphp

                                <a
                                    href="{{ route($submenu->route_name, str_starts_with($submenu->route_name, 'doctor.visits.') && request()->filled('date') ? ['date'=>request()->query('date')] : []) }}"
                                    @click="mobileSidebar = false; try { sessionStorage.setItem('erp.sidebar.keepOpen', '{{ (int) $menu->id }}') } catch (e) {}"
                                    title="{{ $submenu->name }}"
                                    @if($submenuIsActive)
                                        aria-current="page"
                                    @endif

                                    @class([
                                        'group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition-all duration-200',
                                        'erp-sidebar-active font-semibold'
                                            => $submenuIsActive,

                                        'text-slate-300 hover:bg-current/10 hover:text-white'
                                            => !$submenuIsActive,
                                    ])
                                >

                                    {{-- Submenu Icon --}}
                                    <i
                                        data-lucide="{{ $submenu->icon ?: 'circle' }}"
                                        class="h-4 w-4 shrink-0"
                                    ></i>


                                    {{-- Submenu Label --}}
                                    <span class="min-w-0 truncate">
                                        {{ $submenu->name }}
                                    </span>

                                </a>

                            @endforeach

                        </div>

                    </div>

                </div>

            @endforeach

        @else

            {{-- ==================================================
                 EMPTY NAVIGATION STATE
            =================================================== --}}

            <div
                x-show="!sidebarCollapsed || mobileSidebar"
                x-cloak
                class="mt-6 rounded-xl
                       border border-current/10
                       bg-current/5 p-4 text-center"
            >

                <div
                    class="mx-auto mb-3 flex h-10 w-10
                           items-center justify-center
                           rounded-lg bg-current/10
                           text-slate-300"
                >
                    <i data-lucide="folder-lock"
                       class="h-5 w-5"></i>
                </div>

                <p class="text-sm font-semibold text-white">
                    No Navigation Modules
                </p>

                <p class="mt-2 text-xs leading-5 text-slate-300">
                    No menus are currently available for
                    this dashboard and your user permissions.
                </p>

            </div>

        @endif

    </nav>


    {{-- ======================================================
         SIDEBAR FOOTER
    ======================================================= --}}



</aside>
