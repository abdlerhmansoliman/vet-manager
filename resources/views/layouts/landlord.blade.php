<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? __('Platform Management') }} &mdash; {{ __('VetManager Landlord Console') }}</title>
    <meta name="description" content="{{ __('Central superadministrator console for VetManager multi-tenant veterinary platform.') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] { display: none !important; }
        body { font-family: 'Plus Jakarta Sans', 'IBM Plex Sans Arabic', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        .material-symbols-outlined {
            display: inline-block;
            width: 1em;
            height: 1em;
            line-height: 1 !important;
            box-sizing: content-box;
            overflow: hidden;
            white-space: nowrap;
            direction: ltr;
            vertical-align: middle;
        }
    </style>
</head>
<body class="min-h-full bg-[#fbf9f6] text-[#0f172a] antialiased selection:bg-[#0d9488] selection:text-white">
    <div class="min-h-screen flex">
        <!-- Persistent Warm Clinical Sidebar -->
        <aside class="fixed start-0 top-0 min-h-screen w-72 bg-white border-e border-[#e2e8f0] z-40 hidden lg:flex flex-col justify-between">
            <div class="flex flex-col">
                <!-- Brand -->
                <div class="h-16 px-6 flex items-center justify-between border-b border-[#f1f5f9]">
                    <a href="{{ route('landlord.dashboard') }}" class="flex items-center gap-2.5 group" id="brand-link">
                        <div class="w-9 h-9 rounded-lg bg-[#0d9488]/10 text-[#0d9488] flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">science</span>
                        </div>
                        <div class="flex flex-col">
                            <span class="font-bold text-[18px] text-[#0d9488] leading-none tracking-tight">VetManager</span>
                            <span class="text-[11px] font-medium text-[#475569] mt-0.5">{{ __('Central Controller') }}</span>
                        </div>
                    </a>
                    <span class="px-2 py-0.5 rounded-full bg-[#0d9488]/10 text-[#0d9488] text-[10px] font-bold tracking-wider uppercase">{{ __('LANDLORD') }}</span>
                </div>

                <!-- Navigation -->
                <nav class="px-4 py-6 flex flex-col gap-1">
                    <a href="{{ route('landlord.dashboard') }}"
                       class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('landlord.dashboard') || request()->routeIs('landlord.tenants.show') || request()->routeIs('landlord.tenants.edit') ? 'bg-[#0d9488] text-white shadow-xs' : 'text-[#475569] hover:bg-[#f1f5f9] hover:text-[#0f172a]' }}">
                        <span class="material-symbols-outlined text-[20px]">dns</span>
                        <span>{{ __('Clinics Console') }}</span>
                    </a>

                    <a href="{{ route('landlord.tenants.create') }}"
                       class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('landlord.tenants.create') ? 'bg-[#0d9488] text-white shadow-xs' : 'text-[#475569] hover:bg-[#f1f5f9] hover:text-[#0f172a]' }}">
                        <span class="material-symbols-outlined text-[20px]">add_business</span>
                        <span>{{ __('Provision Clinic') }}</span>
                    </a>

                    <a href="{{ route('landlord.plans.index') }}"
                       class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('landlord.plans.*') ? 'bg-[#0d9488] text-white shadow-xs' : 'text-[#475569] hover:bg-[#f1f5f9] hover:text-[#0f172a]' }}">
                        <span class="material-symbols-outlined text-[20px]">payments</span>
                        <span>{{ __('Subscription Plans') }}</span>
                    </a>

                    @if (auth('landlord')->user()?->role->isSuperAdmin())
                        <a href="{{ route('landlord.admins.index') }}"
                           class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('landlord.admins.*') ? 'bg-[#0d9488] text-white shadow-xs' : 'text-[#475569] hover:bg-[#f1f5f9] hover:text-[#0f172a]' }}">
                            <span class="material-symbols-outlined text-[20px]">admin_panel_settings</span>
                            <span>{{ __('Central Admins') }}</span>
                        </a>
                    @endif

                    <a href="{{ route('landlord.profile.edit') }}"
                       class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('landlord.profile.*') ? 'bg-[#0d9488] text-white shadow-xs' : 'text-[#475569] hover:bg-[#f1f5f9] hover:text-[#0f172a]' }}">
                        <span class="material-symbols-outlined text-[20px]">manage_accounts</span>
                        <span>{{ __('Account Settings') }}</span>
                    </a>
                </nav>
            </div>

            <!-- Infrastructure Health Footer Card -->
            <div class="p-4 m-4 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] flex flex-col gap-2.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-semibold text-[#475569] uppercase tracking-wider">{{ __('Infrastructure') }}</span>
                    <span class="inline-flex items-center gap-1.5 text-xs text-[#0d9488] font-semibold">
                        <span class="w-2 h-2 rounded-full bg-[#10b981]"></span>{{ __('Online') }}
                    </span>
                </div>
                <div class="flex flex-col gap-1.5 text-xs text-[#475569]">
                    <div class="flex items-center justify-between">
                        <span>MySQL 8.0</span>
                        <span class="font-medium text-[#0f172a]">{{ __('DB-Per-Tenant') }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span>{{ __('Storage') }}</span>
                        <span class="font-medium text-[#0f172a]">MinIO S3 / R2</span>
                    </div>
                </div>
                <div class="pt-2 border-t border-[#e2e8f0] flex items-center justify-between text-[11px]">
                    <a href="/up" target="_blank" class="text-[#475569] hover:text-[#0d9488] font-medium inline-flex items-center gap-1">
                        <span>{{ __('Platform Health') }}</span>
                        <span class="material-symbols-outlined text-[13px] rtl:rotate-180">arrow_forward</span>
                    </a>
                    <span class="font-mono text-[#94a3b8]">v13</span>
                </div>
            </div>
        </aside>

        <!-- Main Column -->
        <div class="flex-1 lg:ps-72 flex flex-col min-w-0">
            <!-- Sticky Top Header -->
            <header class="sticky top-0 z-30 h-16 bg-white/90 backdrop-blur-md border-b border-[#e2e8f0] px-4 sm:px-8 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 lg:hidden">
                    <a href="{{ route('landlord.dashboard') }}" class="flex items-center gap-2 font-bold text-[#0d9488]">
                        <span class="material-symbols-outlined">science</span>
                        <span>{{ __('VetManager Landlord') }}</span>
                    </a>
                </div>

                <div class="hidden lg:flex items-center gap-2 text-xs text-[#475569]">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#10b981]/10 text-[#047857] font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>
                        {{ __('All Tenant DBs Healthy') }}
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    <form action="{{ route('locale.update') }}" method="POST" class="inline">
                        @csrf
                        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}">
                        <button type="submit"
                                id="btn-landlord-locale"
                                title="{{ __('Switch Language') }}"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#f8fafc] hover:bg-[#f1f5f9] border border-[#e2e8f0] text-[#0f172a] text-xs font-semibold transition-colors cursor-pointer">
                            <span class="material-symbols-outlined text-[#0d9488] text-[16px]">translate</span>
                            <span>{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</span>
                        </button>
                    </form>

                    <a href="{{ route('landlord.tenants.create') }}"
                       id="btn-open-provision"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-semibold text-white bg-[#0d9488] hover:bg-[#0faa9c] shadow-xs transition-colors">
                        <span class="material-symbols-outlined text-[18px]">add</span>
                        <span>{{ __('Provision Clinic') }}</span>
                    </a>

                    @if (auth('landlord')->check())
                        <div class="flex items-center gap-3 ps-3 border-s border-[#e2e8f0]">
                            <a href="{{ route('landlord.profile.edit') }}"
                               title="{{ __('Account Settings') }}"
                               class="hidden md:flex flex-col text-end hover:opacity-80 transition-opacity">
                                <span class="text-xs font-semibold text-[#0f172a] leading-tight">
                                    {{ auth('landlord')->user()->name }}
                                </span>
                                <span class="text-[10px] text-[#0d9488] uppercase tracking-wider font-semibold">
                                    {{ auth('landlord')->user()->role->label() }}
                                </span>
                            </a>

                            <form action="{{ route('landlord.logout') }}" method="POST" class="inline">
                                @csrf
                                <button type="submit"
                                        id="btn-landlord-logout"
                                        title="{{ __('Sign out of Operations Console') }}"
                                        class="p-2 rounded-xl text-[#475569] hover:text-[#ef4444] hover:bg-[#f1f5f9] border border-[#e2e8f0] transition-colors cursor-pointer">
                                    <span class="material-symbols-outlined text-[18px]">logout</span>
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </header>

            <!-- Global Flash Alerts -->
            <div class="max-w-[1440px] w-full mx-auto px-4 sm:px-8 pt-6">
                @if (session('success'))
                    <div id="flash-success" class="flex items-start justify-between p-4 mb-2 rounded-xl bg-[#ecfdf5] border border-[#a7f3d0] text-[#065f46] shadow-2xs">
                        <div class="flex items-center gap-3">
                            <span class="material-symbols-outlined text-[#10b981]">check_circle</span>
                            <div>
                                <h4 class="font-semibold text-sm">{{ __('Operation Successful') }}</h4>
                                <p class="text-xs mt-0.5">{{ session('success') }}</p>
                            </div>
                        </div>
                        <button type="button" onclick="document.getElementById('flash-success').remove()" class="text-[#059669] hover:text-[#064e3b] p-1">
                            <span class="material-symbols-outlined text-[18px]">close</span>
                        </button>
                    </div>
                @endif

                @if ($errors->any())
                    <div id="flash-errors" class="flex items-start justify-between p-4 mb-2 rounded-xl bg-[#fef2f2] border border-[#fecaca] text-[#991b1b] shadow-2xs">
                        <div class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-[#ef4444]">error</span>
                            <div>
                                <h4 class="font-semibold text-sm">{{ __('Validation Errors Occurred') }}</h4>
                                <ul class="text-xs mt-1 list-disc list-inside space-y-0.5">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        <button type="button" onclick="document.getElementById('flash-errors').remove()" class="text-[#dc2626] hover:text-[#7f1d1d] p-1">
                            <span class="material-symbols-outlined text-[18px]">close</span>
                        </button>
                    </div>
                @endif
            </div>

            <!-- Main Content Area -->
            <main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-8 py-6">
                @yield('content')
            </main>

            <!-- Footer -->
            <footer class="border-t border-[#e2e8f0] py-5 mt-8 bg-white/60">
                <div class="max-w-[1440px] mx-auto px-4 sm:px-8 flex flex-col sm:flex-row items-center justify-between text-xs text-[#475569] gap-2">
                    <div class="flex items-center gap-2">
                        <span>{{ __('VetManager Central Platform Engine') }} &copy; {{ date('Y') }}</span>
                        <span>&bull;</span>
                        <span class="text-[#0d9488] font-mono">PHP 8.3 &bull; Laravel 13</span>
                    </div>
                    <div class="flex items-center gap-4">
                        <span>{{ __('Architecture:') }} <strong class="text-[#0f172a]">{{ __('Database-Per-Tenant') }}</strong></span>
                        <a href="/up" target="_blank" class="text-[#0d9488] hover:underline font-medium">{{ __('Platform Health') }}</a>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    @stack('modals')
    @stack('scripts')
</body>
</html>
