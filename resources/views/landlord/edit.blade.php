@extends('layouts.landlord')

@section('content')
<div class="max-w-xl mx-auto space-y-6">
    <div>
        <a href="{{ route('landlord.dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
            <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
            <span>{{ __('Back to Clinics Console') }}</span>
        </a>
        <h1 class="text-2xl font-bold text-[#0f172a] mt-1">{{ __('Edit Clinic Configuration') }}</h1>
        <p class="text-sm text-[#475569] mt-0.5">{{ $tenant->name }} (<span class="font-mono">{{ $tenant->slug }}</span>)</p>
    </div>

    <form action="{{ route('landlord.tenants.update', $tenant) }}" method="POST" class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-5">
        @csrf
        @method('PUT')

        <div>
            <label for="edit-name" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Clinic Name') }}</label>
            <input type="text" name="name" id="edit-name" value="{{ old('name', $tenant->name) }}" required
                   class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
        </div>

        <div>
            <label for="edit-plan" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Subscription Plan Tier') }}</label>
            <select name="plan" id="edit-plan" class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-sm focus:border-[#0d9488] focus:ring-0">
                @foreach ($availablePlans as $plan)
                    <option value="{{ $plan->slug }}" {{ (old('plan', $tenant->planSlug()) === $plan->slug) ? 'selected' : '' }}>
                        {{ $plan->name }} ({{ __(':gb GB default cap', ['gb' => round($plan->storage_limit_bytes / 1073741824)]) }})
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="edit-storage" class="block text-xs font-medium text-[#475569] mb-1">{{ __('Storage Quota Ceiling (GB)') }}</label>
            <input type="number" name="storage_limit_gb" id="edit-storage" min="1" max="2000" required
                   value="{{ old('storage_limit_gb', round($tenant->storage_limit_bytes / 1073741824)) }}"
                   class="w-full px-3.5 py-2.5 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] font-mono text-sm focus:border-[#0d9488] focus:ring-0">
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#f1f5f9]">
            <a href="{{ route('landlord.dashboard') }}" class="px-4 py-2.5 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] text-[#0f172a] text-xs font-semibold">{{ __('Cancel') }}</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                {{ __('Save Configuration') }}
            </button>
        </div>
    </form>
</div>
@endsection
