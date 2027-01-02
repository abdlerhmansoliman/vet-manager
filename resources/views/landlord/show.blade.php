@extends('layouts.landlord')

@section('content')
<div class="space-y-6">
    <!-- Top Header -->
    <div class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
            <a href="{{ route('landlord.dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
                <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
                <span>{{ __('Back to Clinics Console') }}</span>
            </a>
            <div class="flex items-center gap-3 flex-wrap pt-1">
                <h1 class="text-2xl font-bold text-[#0f172a]">{{ $tenant->name }}</h1>
                @if ($tenant->isActive())
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#ecfdf5] text-[#047857]">{{ __('Active') }}</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#fffbeb] text-[#b45309]">{{ __(ucfirst($tenant->status->value)) }}</span>
                @endif
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#0d9488]/10 text-[#0d9488]">
                    {{ __(':plan Plan', ['plan' => $tenant->planName()]) }}
                </span>
            </div>
            <p class="text-xs text-[#475569] font-mono">
                {{ $tenant->slug }}.vetmanager.local &bull; {{ __('DB:') }} {{ $tenant->database_name }} &bull; {{ __('ID:') }} {{ $tenant->id }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('landlord.tenants.edit', $tenant) }}" class="px-4 py-2 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] text-[#0f172a] text-xs font-semibold">{{ __('Edit Config') }}</a>
            <form action="{{ route('landlord.tenants.migrate', $tenant) }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold cursor-pointer">{{ __('Run Migrations') }}</button>
            </form>
        </div>
    </div>

    <!-- Clinical Telemetry & Storage -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-4">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('Live Clinical Telemetry') }}</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="p-3 rounded-xl bg-[#f8fafc] border border-[#e2e8f0]">
                    <span class="text-[11px] text-[#475569] block">{{ __('Patients') }}</span>
                    <span class="text-xl font-bold text-[#0f172a] font-mono">{{ $clinicalMetrics['patients_count'] }}</span>
                </div>
                <div class="p-3 rounded-xl bg-[#f8fafc] border border-[#e2e8f0]">
                    <span class="text-[11px] text-[#475569] block">{{ __('Cases') }}</span>
                    <span class="text-xl font-bold text-[#0f172a] font-mono">{{ $clinicalMetrics['cases_count'] }}</span>
                </div>
                <div class="p-3 rounded-xl bg-[#f8fafc] border border-[#e2e8f0]">
                    <span class="text-[11px] text-[#475569] block">{{ __('Visits') }}</span>
                    <span class="text-xl font-bold text-[#0f172a] font-mono">{{ $clinicalMetrics['visits_count'] }}</span>
                </div>
                <div class="p-3 rounded-xl bg-[#f8fafc] border border-[#e2e8f0]">
                    <span class="text-[11px] text-[#475569] block">{{ __('Media') }}</span>
                    <span class="text-xl font-bold text-[#0f172a] font-mono">{{ $clinicalMetrics['images_count'] }}</span>
                </div>
            </div>
        </div>

        <div class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-4">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('MinIO S3 Storage Quota') }}</h2>
            <div class="space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-[#475569]">{{ __('Consumed:') }}</span>
                    <span class="font-mono text-[#0f172a] font-bold">{{ $tenant->formattedStorageUsed() }} / {{ $tenant->formattedStorageLimit() }} ({{ $tenant->storageUsagePercentage() }}%)</span>
                </div>
                <div class="w-full bg-[#e2e8f0] rounded-full h-2.5 overflow-hidden">
                    <div class="bg-[#0d9488] h-2.5 rounded-full" style="width: {{ max($tenant->storageUsagePercentage(), 2) }}%"></div>
                </div>
                <p class="text-[11px] text-[#475569]">{{ __('Isolated per-tenant S3 prefix with presigned URL uploads.') }}</p>
            </div>
        </div>
    </div>

    <!-- Staff Lookup -->
    <div class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('Global Staff Directory (:count)', ['count' => $tenant->staffLookups->count()]) }}</h2>
            <span class="text-xs text-[#94a3b8] font-mono">tenant_staff_lookup</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @forelse ($tenant->staffLookups as $staff)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-[#f8fafc] border border-[#e2e8f0] text-xs font-mono text-[#0f172a]">
                    <span class="material-symbols-outlined text-[#475569] text-[14px]">person</span>
                    <span>{{ $staff->email }}</span>
                </span>
            @empty
                <span class="text-xs text-[#475569] italic">{{ __('No staff accounts registered in central discovery lookup.') }}</span>
            @endforelse
        </div>
    </div>

    <!-- Subscriptions & Billing History -->
    <div class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs space-y-5">
        <div class="flex items-center justify-between">
            <h2 class="text-xs font-bold text-[#0d9488] uppercase tracking-wider">{{ __('Subscription & Billing') }}</h2>
            @if ($tenant->activeSubscription)
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#ecfdf5] text-[#047857]">
                    {{ $tenant->activeSubscription->status->label() }} &bull; {{ $tenant->activeSubscription->plan?->name }}
                </span>
            @endif
        </div>

        <form action="{{ route('landlord.tenants.subscriptions.store', $tenant) }}" method="POST" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end bg-[#f8fafc] p-4 rounded-xl border border-[#e2e8f0]">
            @csrf
            <div>
                <label class="block text-xs text-[#475569] mb-1">{{ __('Plan') }}</label>
                <select name="plan_id" class="w-full px-3 py-2 rounded-lg bg-white border border-[#e2e8f0] text-[#0f172a] text-xs">
                    @foreach ($availablePlans as $plan)
                        <option value="{{ $plan->id }}" {{ ($tenant->activeSubscription?->plan_id === $plan->id) ? 'selected' : '' }}>
                            {{ $plan->name }} ({{ $plan->currency }} {{ number_format((float) $plan->price_monthly, 2) }}/{{ __('mo') }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#475569] mb-1">{{ __('Cycle') }}</label>
                <select name="billing_cycle" class="w-full px-3 py-2 rounded-lg bg-white border border-[#e2e8f0] text-[#0f172a] text-xs">
                    <option value="monthly">{{ __('Monthly') }}</option>
                    <option value="yearly">{{ __('Yearly') }}</option>
                    <option value="custom">{{ __('Custom') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#475569] mb-1">{{ __('Status') }}</label>
                <select name="status" class="w-full px-3 py-2 rounded-lg bg-white border border-[#e2e8f0] text-[#0f172a] text-xs">
                    <option value="active">{{ __('Active') }}</option>
                    <option value="trialing">{{ __('Trialing') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-xs text-[#475569] mb-1">{{ __('Notes') }}</label>
                <input type="text" name="notes" placeholder="{{ __('Optional note...') }}" class="w-full px-3 py-2 rounded-lg bg-white border border-[#e2e8f0] text-[#0f172a] text-xs">
            </div>
            <button type="submit" class="px-4 py-2 rounded-lg bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold transition-colors cursor-pointer">
                {{ __('Assign / Renew') }}
            </button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs text-[#475569]">
                <thead>
                    <tr class="border-b border-[#e2e8f0] uppercase text-[11px]">
                        <th class="py-2.5 pe-4">{{ __('Plan') }}</th>
                        <th class="py-2.5 pe-4">{{ __('Status') }}</th>
                        <th class="py-2.5 pe-4">{{ __('Cycle') }}</th>
                        <th class="py-2.5 pe-4">{{ __('Price') }}</th>
                        <th class="py-2.5 pe-4">{{ __('Period') }}</th>
                        <th class="py-2.5 text-end">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @forelse ($tenant->subscriptions as $sub)
                        <tr>
                            <td class="py-2.5 pe-4 font-semibold text-[#0f172a]">{{ $sub->plan?->name ?? '—' }}</td>
                            <td class="py-2.5 pe-4">{{ $sub->status->label() }}</td>
                            <td class="py-2.5 pe-4">{{ $sub->billing_cycle->label() }}</td>
                            <td class="py-2.5 pe-4 font-mono text-[#0f172a]">{{ $sub->currency }} {{ number_format((float) $sub->price_paid, 2) }}</td>
                            <td class="py-2.5 pe-4 font-mono">
                                {{ $sub->starts_at?->format('Y-m-d') ?? '—' }} &rarr; {{ $sub->ends_at?->format('Y-m-d') ?? '∞' }}
                            </td>
                            <td class="py-2.5 text-end">
                                @if ($sub->status->isUsable())
                                    <form action="{{ route('landlord.subscriptions.cancel', $sub) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-[#a53b29] hover:underline font-semibold cursor-pointer">{{ __('Cancel') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-3 italic">{{ __('No subscription history recorded yet.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
