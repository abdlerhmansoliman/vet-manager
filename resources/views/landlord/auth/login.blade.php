<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ __('Sign In') }} &mdash; {{ __('VetManager Landlord Console') }}</title>
    <meta name="description" content="{{ __('Central superadmin portal authentication for VetManager SaaS platform.') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        body { font-family: 'Plus Jakarta Sans', 'IBM Plex Sans Arabic', sans-serif; }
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
<body class="bg-[#fbf9f6] text-[#0f172a] antialiased">
    <main class="min-h-screen flex flex-col justify-between p-6 sm:p-8">
        <div class="flex items-center justify-end gap-2">
            <form action="{{ route('locale.update') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="locale" value="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}">
                <button type="submit"
                        id="btn-login-locale"
                        class="px-3 py-1 rounded-xl bg-white hover:bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[#0d9488] text-base">translate</span>
                    <span>{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</span>
                </button>
            </form>
            <span class="px-3 py-1 rounded-xl bg-white border border-[#e2e8f0] text-[#475569] text-xs font-semibold flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[#0d9488] text-base">shield_lock</span>
                <span>{{ __('Central Control Plane') }}</span>
            </span>
        </div>

        <div class="w-full max-w-md mx-auto bg-white border border-[#e2e8f0] rounded-xl p-8 shadow-md flex flex-col gap-6">
            <div class="flex flex-col items-center text-center gap-2">
                <div class="w-12 h-12 rounded-xl bg-[#0d9488]/10 text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[26px]">science</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-[28px] font-semibold text-[#0d9488] tracking-tight">VetManager</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-[#0d9488]/10 text-[#0d9488] text-xs font-semibold">{{ __('LANDLORD') }}</span>
                </div>
                <p class="text-sm text-[#475569]">{{ __('Central Operations & Tenancy Controller') }}</p>
            </div>

            @if (session('success'))
                <div class="p-3.5 rounded-xl bg-[#ecfdf5] border border-[#a7f3d0] text-[#065f46] text-xs flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#10b981] text-base">check_circle</span>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="p-3.5 rounded-xl bg-[#fef2f2] border border-[#fecaca] text-[#991b1b] text-xs space-y-1">
                    @foreach ($errors->all() as $error)
                        <div class="flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#ef4444]"></span>
                            <span>{{ $error }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('landlord.login.store') }}" class="flex flex-col gap-4" id="form-landlord-login">
                @csrf

                <div class="flex flex-col gap-1.5">
                    <label for="login-email" class="text-xs font-medium text-[#475569]">{{ __('Administrator Email') }}</label>
                    <input type="email" name="email" id="login-email" required autofocus
                           value="{{ old('email') }}"
                           placeholder="admin@vetmanager.io"
                           class="rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm px-4 py-2.5 focus:border-[#0d9488] focus:ring-0">
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="login-password" class="text-xs font-medium text-[#475569]">{{ __('Console Password') }}</label>
                    <div class="relative flex items-center">
                        <input type="password" name="password" id="login-password" required
                               placeholder="••••••••••••"
                               class="w-full rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm ps-4 pe-10 py-2.5 focus:border-[#0d9488] focus:ring-0">
                        <button id="togglePass" type="button" class="absolute end-3 text-[#475569] hover:text-[#0f172a]">
                            <span class="material-symbols-outlined text-base">visibility</span>
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-xs text-[#475569]">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="remember" value="1" {{ old('remember', true) ? 'checked' : '' }} class="rounded border-[#e2e8f0] text-[#0d9488] focus:ring-0">
                        <span>{{ __('Remember me') }}</span>
                    </label>
                    <span class="font-mono text-[11px] text-[#94a3b8]">TLS 1.3</span>
                </div>

                <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-sm font-semibold flex items-center justify-center gap-2 shadow-xs transition-colors mt-1 cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">login</span>
                    <span>{{ __('Sign In to Control Plane') }}</span>
                </button>
            </form>
        </div>

        <div class="text-center text-xs text-[#475569]">
            {{ __('VetManager Central Platform Engine') }} &copy; {{ date('Y') }} &bull; {{ __('Database-Per-Tenant') }}
        </div>
    </main>

    <script>
        const passInput = document.getElementById('login-password');
        document.getElementById('togglePass').addEventListener('click', (e) => {
            const isPass = passInput.type === 'password';
            passInput.type = isPass ? 'text' : 'password';
            e.currentTarget.querySelector('span').textContent = isPass ? 'visibility_off' : 'visibility';
        });
    </script>
</body>
</html>
