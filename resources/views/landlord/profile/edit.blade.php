@extends('layouts.landlord')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <a href="{{ route('landlord.dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
            <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
            <span>{{ __('Back to Clinics Console') }}</span>
        </a>
        <div class="flex items-center justify-between flex-wrap gap-2 mt-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0f172a]">{{ __('Account Settings') }}</h1>
                <p class="text-sm text-[#475569] mt-0.5">{{ __('Update your central administrator display name, sign-in email, and password.') }}</p>
            </div>
            <span class="px-3 py-1 rounded-full bg-[#0d9488]/10 text-[#0d9488] text-xs font-semibold">
                {{ $admin->role->label() }}
            </span>
        </div>
    </div>

    <!-- Profile Information Card -->
    <form action="{{ route('landlord.profile.update') }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-5">
        @csrf
        @method('PUT')

        <div class="flex items-center gap-2 border-b border-[#f1f5f9] pb-3">
            <span class="material-symbols-outlined text-[#0d9488] text-[20px]">person</span>
            <h2 class="text-sm font-bold text-[#0f172a]">{{ __('Profile Information') }}</h2>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="profile-name" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Full Name') }} *</label>
                <input type="text" name="name" id="profile-name" value="{{ old('name', $admin->name) }}" required
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label for="profile-email" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Email Address') }} *</label>
                <input type="email" name="email" id="profile-email" value="{{ old('email', $admin->email) }}" required
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
        </div>

        <div>
            <label for="profile-current-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Current Password (required when changing email)') }}</label>
            <input type="password" name="current_password" id="profile-current-password" autocomplete="current-password"
                   placeholder="••••••••••••"
                   class="w-full sm:w-80 px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
        </div>

        <div class="flex justify-end pt-3 border-t border-[#f1f5f9]">
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                {{ __('Save Profile') }}
            </button>
        </div>
    </form>

    <!-- Security / Password Card -->
    <form action="{{ route('landlord.profile.password.update') }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-5">
        @csrf
        @method('PUT')

        <div class="flex items-center gap-2 border-b border-[#f1f5f9] pb-3">
            <span class="material-symbols-outlined text-[#0d9488] text-[20px]">lock</span>
            <h2 class="text-sm font-bold text-[#0f172a]">{{ __('Change Password') }}</h2>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label for="security-current-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Current Password') }} *</label>
                <input type="password" name="current_password" id="security-current-password" required autocomplete="current-password"
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label for="security-new-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('New Password') }} *</label>
                <input type="password" name="password" id="security-new-password" required minlength="8" autocomplete="new-password"
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label for="security-confirm-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Confirm New Password') }} *</label>
                <input type="password" name="password_confirmation" id="security-confirm-password" required minlength="8" autocomplete="new-password"
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
        </div>

        <div class="flex justify-end pt-3 border-t border-[#f1f5f9]">
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                {{ __('Update Password') }}
            </button>
        </div>
    </form>
</div>
@endsection
