@extends('layouts.landlord')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <a href="{{ route('landlord.dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
            <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
            <span>{{ __('Back to Clinics Console') }}</span>
        </a>
        <h1 class="text-2xl font-bold text-[#0f172a] mt-1">{{ __('Provision New Veterinary Clinic') }}</h1>
        <p class="text-sm text-[#475569] mt-0.5">{{ __('Creates an isolated tenant database, runs clinical migrations, assigns a subscription plan, and seeds the clinic owner.') }}</p>
    </div>

    <form action="{{ route('landlord.tenants.store') }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-6">
        @csrf

        <div class="space-y-4">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('1. Clinic Identity & Tenant Slug') }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="provision-name" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Clinic Name') }} *</label>
                    <input type="text" name="name" id="provision-name" value="{{ old('name') }}" required placeholder="{{ __('e.g. Nile Valley Vet Hospital') }}"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
                <div>
                    <label for="provision-slug" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Tenant Slug') }} *</label>
                    <input type="text" name="slug" id="provision-slug" value="{{ old('slug') }}" required placeholder="{{ __('e.g. nilevalley') }}"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] font-mono text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
            </div>
        </div>

        <div class="space-y-3 pt-4 border-t border-[#f1f5f9]">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('2. Subscription Plan & Storage Quota') }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                @foreach ($availablePlans as $plan)
                    @php $defaultGb = round($plan->storage_limit_bytes / 1073741824); @endphp
                    <label class="cursor-pointer border border-[#e2e8f0] rounded-xl p-4 bg-[#f8fafc] hover:border-[#0d9488] transition flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[#0f172a] uppercase tracking-wider">{{ $plan->name }}</span>
                            <input type="radio" name="plan" value="{{ $plan->slug }}" {{ (old('plan', 'clinic') === $plan->slug) ? 'checked' : '' }}
                                   onchange="document.getElementById('provision-storage').value = {{ $defaultGb }}"
                                   class="text-[#0d9488] focus:ring-0">
                        </div>
                        <div>
                            <span class="block text-xl font-bold text-[#0f172a] font-mono">{{ $defaultGb }} <span class="text-xs font-normal text-[#475569]">GB</span></span>
                            <span class="block text-[11px] text-[#475569]">{{ $plan->currency }} {{ number_format((float) $plan->price_monthly, 2) }}/{{ __('mo') }}</span>
                        </div>
                    </label>
                @endforeach
            </div>

            <div>
                <label for="provision-storage" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Custom Storage Ceiling (GB)') }}</label>
                <input type="number" name="storage_limit_gb" id="provision-storage" min="1" max="2000" value="{{ old('storage_limit_gb', 20) }}"
                       class="w-48 px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] font-mono text-sm focus:border-[#0d9488] focus:ring-0">
            </div>
        </div>

        <div class="space-y-4 pt-4 border-t border-[#f1f5f9]">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('3. Initial Clinic Owner Account') }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="owner-name" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Owner Name') }} *</label>
                    <input type="text" name="owner_name" id="owner-name" value="{{ old('owner_name') }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
                <div>
                    <label for="owner-email" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Owner Email') }} *</label>
                    <input type="email" name="owner_email" id="owner-email" value="{{ old('owner_email') }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
                <div>
                    <label for="owner-password" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Password') }} *</label>
                    <input type="password" name="owner_password" id="owner-password" required minlength="8"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#f1f5f9]">
            <a href="{{ route('landlord.dashboard') }}" class="px-4 py-2.5 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] text-[#0f172a] text-xs font-semibold">{{ __('Cancel') }}</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                {{ __('Provision Clinic & Database') }}
            </button>
        </div>
    </form>
</div>
@endsection
