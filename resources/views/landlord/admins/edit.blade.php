@extends('layouts.landlord')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('landlord.admins.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
            <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
            <span>{{ __('Back to Central Admins') }}</span>
        </a>
        <h1 class="text-2xl font-bold text-[#0f172a] mt-1">{{ __('Edit Central Administrator: :name', ['name' => $admin->name]) }}</h1>
    </div>

    <form action="{{ route('landlord.admins.update', $admin) }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-4">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="admin-name" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Full Name') }} *</label>
                <input type="text" name="name" id="admin-name" value="{{ old('name', $admin->name) }}" required
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
            <div>
                <label for="admin-email" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Email Address') }} *</label>
                <input type="email" name="email" id="admin-email" value="{{ old('email', $admin->email) }}" required
                       class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
        </div>

        <div>
            <label for="admin-role" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Role') }} *</label>
            <select name="role" id="admin-role" required
                    class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" {{ old('role', $admin->role->value) === $role->value ? 'selected' : '' }}>
                        {{ $role->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="pt-3 border-t border-[#f1f5f9] space-y-3">
            <p class="text-xs font-semibold text-[#475569]">{{ __('Reset Password (leave blank to keep current password)') }}</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="admin-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('New Password') }}</label>
                    <input type="password" name="password" id="admin-password" minlength="8" autocomplete="new-password"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
                <div>
                    <label for="admin-password-confirmation" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Confirm New Password') }}</label>
                    <input type="password" name="password_confirmation" id="admin-password-confirmation" minlength="8" autocomplete="new-password"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
            </div>
        </div>

        <label class="inline-flex items-center gap-2 text-xs text-[#475569] cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $admin->is_active ? '1' : '0') === '1' ? 'checked' : '' }} class="rounded border-[#e2e8f0] text-[#0d9488] focus:ring-0">
            <span>{{ __('Active (can sign in to Central Console)') }}</span>
        </label>

        <div class="flex justify-end gap-3 pt-4 border-t border-[#f1f5f9]">
            <a href="{{ route('landlord.admins.index') }}" class="px-4 py-2.5 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] text-[#0f172a] text-xs font-semibold">{{ __('Cancel') }}</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                {{ __('Save Changes') }}
            </button>
        </div>
    </form>
</div>
@endsection
