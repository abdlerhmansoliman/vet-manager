@extends('layouts.landlord')

@section('content')
<div class="space-y-6">

    <!-- Page Title Banner -->
    <section class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1 max-w-2xl">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2.5 py-0.5 rounded-full bg-[#0d9488]/10 text-[#0d9488] text-xs font-semibold">
                    {{ __(':count Registered Clinics', ['count' => $metrics['total_clinics']]) }}
                </span>
                <span class="text-xs text-[#475569]">&bull; PHP 8.3 &bull; {{ __('Database-Per-Tenant') }}</span>
            </div>
            <h1 class="text-2xl sm:text-[30px] font-bold text-[#0f172a] tracking-tight">
                {{ __('Multi-Clinic Operations Console') }}
            </h1>
            <p class="text-sm text-[#475569]">
                {{ __('Superadmin control plane orchestrating isolated MySQL tenant databases, MinIO S3 / R2 storage boundaries, subscription plans, and global staff routing.') }}
            </p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('landlord.plans.index') }}" class="h-10 px-4 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] border border-[#e2e8f0] text-[#0f172a] text-sm font-semibold flex items-center gap-2 transition-colors">
                <span class="material-symbols-outlined text-[#0d9488] text-[18px]">payments</span>
                <span>{{ __('Manage Plans') }}</span>
            </a>
            <form action="{{ route('landlord.tenants.migrate-all') }}" method="POST" class="inline" onsubmit="return confirm('{{ __('Execute latest database migrations across ALL active tenant databases?') }}');">
                @csrf
                <button type="submit" id="btn-migrate-all" class="h-10 px-4 rounded-xl bg-[#f1f5f9] hover:bg-[#e2e8f0] border border-[#e2e8f0] text-[#0f172a] text-sm font-semibold flex items-center gap-2 transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[#0d9488] text-[18px]">sync</span>
                    <span>{{ __('Migrate All DBs') }}</span>
                </button>
            </form>
        </div>
    </section>

    <!-- 5-Card KPI Strip -->
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 items-stretch">
        <div class="bg-white border border-[#e2e8f0] rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#475569] uppercase tracking-wider">{{ __('Total Clinics') }}</span>
                <div class="w-9 h-9 rounded-lg bg-[#0d9488]/10 text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">apartment</span>
                </div>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-3xl font-bold text-[#0f172a] tabular-nums">{{ $metrics['total_clinics'] }}</span>
                <span class="text-xs text-[#475569]">{{ __('Practices') }}</span>
            </div>
            <div class="flex items-center gap-3 text-xs font-medium tabular-nums">
                <span class="text-[#0d9488]">{{ __(':count Active', ['count' => $metrics['active_clinics']]) }}</span>
                <span class="text-[#a53b29]">{{ __(':count Suspended', ['count' => $metrics['suspended_clinics']]) }}</span>
            </div>
        </div>

        <div class="bg-white border border-[#e2e8f0] rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#475569] uppercase tracking-wider">{{ __('Global Staff') }}</span>
                <div class="w-9 h-9 rounded-lg bg-[#f1f5f9] text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">group</span>
                </div>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-3xl font-bold text-[#0f172a] tabular-nums">{{ $globalStaffCount }}</span>
                <span class="text-xs text-[#475569]">{{ __('Indexed Users') }}</span>
            </div>
            <span class="text-xs text-[#475569] font-mono">tenant_staff_lookup</span>
        </div>

        <div class="bg-white border border-[#e2e8f0] rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#475569] uppercase tracking-wider">{{ __('Cloud Storage') }}</span>
                <div class="w-9 h-9 rounded-lg bg-[#f1f5f9] text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">cloud_done</span>
                </div>
            </div>
            @php
                $usedGb = round(($metrics['total_storage_used_bytes'] ?? 0) / 1073741824, 2);
                $limitGb = round(($metrics['total_storage_limit_bytes'] ?? 0) / 1073741824, 0);
            @endphp
            <div class="flex items-baseline gap-1.5">
                <span class="text-2xl font-bold text-[#0f172a] tabular-nums">{{ $usedGb }} GB</span>
                <span class="text-xs text-[#475569] font-mono">/ {{ $limitGb }} GB</span>
            </div>
            <span class="text-xs text-[#475569]">{{ __('MinIO S3 Quota') }}</span>
        </div>

        <div class="bg-white border border-[#e2e8f0] rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#475569] uppercase tracking-wider">{{ __('Clinical Records') }}</span>
                <div class="w-9 h-9 rounded-lg bg-[#f1f5f9] text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">pets</span>
                </div>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-3xl font-bold text-[#0f172a] tabular-nums">{{ $metrics['total_patients'] }}</span>
                <span class="text-xs text-[#475569]">{{ __('Patients') }}</span>
            </div>
            <span class="text-xs text-[#475569]">{{ __(':cases Cases • :visits Visits', ['cases' => $metrics['total_cases'], 'visits' => $metrics['total_visits']]) }}</span>
        </div>

        <div class="bg-white border border-[#e2e8f0] rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#475569] uppercase tracking-wider">{{ __('Plan Distribution') }}</span>
                <div class="w-9 h-9 rounded-lg bg-[#0d9488]/10 text-[#0d9488] flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">workspace_premium</span>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                @foreach ($availablePlans->take(4) as $p)
                    <div class="flex items-center justify-between">
                        <span class="text-[#475569] truncate">{{ $p->name }}</span>
                        <span class="font-bold text-[#0f172a] font-mono">{{ $metrics['plan_counts'][$p->slug] ?? 0 }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Clinics Directory & Filter Bar -->
    <section class="bg-white border border-[#e2e8f0] rounded-xl shadow-2xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#f1f5f9] flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Status Filter Tabs -->
            <div class="flex items-center gap-1.5 flex-wrap">
                @foreach (['all' => __('All'), 'active' => __('Active'), 'suspended' => __('Suspended'), 'provisioning' => __('Provisioning')] as $stVal => $stLabel)
                    <a href="{{ route('landlord.dashboard', ['status' => $stVal, 'plan' => $currentPlan, 'search' => $searchQuery]) }}"
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ $currentStatus === $stVal ? 'bg-[#0d9488] text-white' : 'bg-[#f1f5f9] text-[#475569] hover:text-[#0f172a]' }}">
                        {{ $stLabel }}
                    </a>
                @endforeach
            </div>

            <!-- Filter Form -->
            <form method="GET" action="{{ route('landlord.dashboard') }}" class="flex items-center gap-2 flex-wrap">
                <input type="hidden" name="status" value="{{ $currentStatus }}">

                <select name="plan" onchange="this.form.submit()"
                        class="px-3 py-2 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] text-xs font-medium focus:border-[#0d9488] focus:ring-0">
                    <option value="all" {{ $currentPlan === 'all' ? 'selected' : '' }}>{{ __('All Plans') }}</option>
                    @foreach ($availablePlans as $plan)
                        <option value="{{ $plan->slug }}" {{ $currentPlan === $plan->slug ? 'selected' : '' }}>
                            {{ $plan->name }}
                        </option>
                    @endforeach
                </select>

                <div class="relative">
                    <span class="material-symbols-outlined text-[#94a3b8] text-[16px] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                    <input type="text" name="search" value="{{ $searchQuery }}" placeholder="{{ __('Search clinics, slug, DB...') }}"
                           class="ps-9 pe-3 py-2 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] placeholder-[#94a3b8] text-xs focus:border-[#0d9488] focus:ring-0 w-56">
                </div>

                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold transition-colors cursor-pointer">
                    {{ __('Filter') }}
                </button>
            </form>
        </div>

        <!-- Clinics Table -->
        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse">
                <thead>
                    <tr class="border-b border-[#e2e8f0] bg-[#f8fafc] text-[11px] font-semibold text-[#475569] uppercase tracking-wider">
                        <th class="py-3 px-5">{{ __('Clinic & Domain') }}</th>
                        <th class="py-3 px-5">{{ __('Isolated Database') }}</th>
                        <th class="py-3 px-5">{{ __('Subscription Plan') }}</th>
                        <th class="py-3 px-5">{{ __('Storage Quota') }}</th>
                        <th class="py-3 px-5 text-center">{{ __('Staff') }}</th>
                        <th class="py-3 px-5">{{ __('Status') }}</th>
                        <th class="py-3 px-5 text-end">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9] text-sm">
                    @forelse ($tenants as $tenant)
                        <tr class="hover:bg-[#f8fafc] transition-colors">
                            <td class="py-4 px-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-lg bg-[#0d9488]/10 text-[#0d9488] font-bold text-sm flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($tenant->name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <a href="{{ route('landlord.tenants.show', $tenant) }}" class="font-bold text-[#0f172a] hover:text-[#0d9488] transition-colors">
                                            {{ $tenant->name }}
                                        </a>
                                        <div class="text-xs text-[#475569] font-mono">{{ $tenant->slug }}.vetmanager.local</div>
                                    </div>
                                </div>
                            </td>

                            <td class="py-4 px-5">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#f1f5f9] border border-[#e2e8f0] font-mono text-xs text-[#0f172a]">
                                    <span class="material-symbols-outlined text-[#0d9488] text-[14px]">database</span>
                                    <span>{{ $tenant->database_name }}</span>
                                </span>
                            </td>

                            <td class="py-4 px-5">
                                @php
                                    $planLabel = $tenant->planName();
                                @endphp
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#0d9488]/10 text-[#0d9488]">
                                    {{ $planLabel }}
                                </span>
                            </td>

                            <td class="py-4 px-5 min-w-[160px]">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between text-xs font-mono">
                                        <span class="text-[#0f172a] font-semibold">{{ $tenant->formattedStorageUsed() }}</span>
                                        <span class="text-[#475569]">/ {{ $tenant->formattedStorageLimit() }}</span>
                                    </div>
                                    <div class="w-full bg-[#e2e8f0] rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-[#0d9488] h-1.5 rounded-full" style="width: {{ max($tenant->storageUsagePercentage(), 2) }}%"></div>
                                    </div>
                                </div>
                            </td>

                            <td class="py-4 px-5 text-center">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#f1f5f9] text-xs font-semibold text-[#0f172a]">
                                    <span class="material-symbols-outlined text-[#475569] text-[14px]">person</span>
                                    <span>{{ $tenant->staff_lookups_count }}</span>
                                </span>
                            </td>

                            <td class="py-4 px-5">
                                @if ($tenant->isActive())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#ecfdf5] text-[#047857]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>{{ __('Active') }}
                                    </span>
                                @elseif ($tenant->isProvisioning())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#ecfeff] text-[#0e7490]">
                                        {{ __('Provisioning') }}
                                    </span>
                                @elseif ($tenant->isFailed())
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#fef2f2] text-[#b91c1c]">
                                        {{ __('Failed') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#fffbeb] text-[#b45309]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#f59e0b]"></span>{{ __('Suspended') }}
                                    </span>
                                @endif
                            </td>

                            <td class="py-4 px-5 text-end">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('landlord.tenants.show', $tenant) }}" class="p-1.5 text-[#475569] hover:text-[#0d9488] hover:bg-[#f1f5f9] rounded-lg transition-colors" title="{{ __('Inspect Clinic') }}">
                                        <span class="material-symbols-outlined text-[18px]">visibility</span>
                                    </a>
                                    <a href="{{ route('landlord.tenants.edit', $tenant) }}" class="p-1.5 text-[#475569] hover:text-[#0d9488] hover:bg-[#f1f5f9] rounded-lg transition-colors" title="{{ __('Edit Plan / Storage') }}">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </a>
                                    <form action="{{ route('landlord.tenants.migrate', $tenant) }}" method="POST" class="inline" onsubmit="return confirm('{{ __('Execute latest migrations on :database?', ['database' => $tenant->database_name]) }}');">
                                        @csrf
                                        <button type="submit" class="p-1.5 text-[#475569] hover:text-[#0d9488] hover:bg-[#f1f5f9] rounded-lg transition-colors cursor-pointer" title="{{ __('Run Migrations') }}">
                                            <span class="material-symbols-outlined text-[18px]">sync</span>
                                        </button>
                                    </form>
                                    <form action="{{ route('landlord.tenants.toggle-status', $tenant) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="p-1.5 text-[#475569] hover:text-[#a53b29] hover:bg-[#f1f5f9] rounded-lg transition-colors cursor-pointer" title="{{ $tenant->isActive() ? __('Suspend Clinic') : __('Activate Clinic') }}">
                                            <span class="material-symbols-outlined text-[18px]">{{ $tenant->isActive() ? 'pause_circle' : 'play_circle' }}</span>
                                        </button>
                                    </form>
                                    <form action="{{ route('landlord.tenants.destroy', $tenant) }}" method="POST" class="inline" onsubmit="return confirm('{{ __('WARNING: Permanently delete :name and DROP :database?', ['name' => $tenant->name, 'database' => $tenant->database_name]) }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 text-[#94a3b8] hover:text-[#ef4444] hover:bg-[#fef2f2] rounded-lg transition-colors cursor-pointer" title="{{ __('Drop DB & Purge') }}">
                                            <span class="material-symbols-outlined text-[18px]">delete</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 px-6 text-center text-[#475569]">
                                <p class="font-semibold text-[#0f172a]">{{ __('No clinics match current criteria') }}</p>
                                <p class="text-xs mt-1">{{ __('Try adjusting your filters or provision a new clinic.') }}</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($tenants->hasPages())
            <div class="p-4 border-t border-[#e2e8f0] bg-[#f8fafc]">
                {{ $tenants->links() }}
            </div>
        @endif
    </section>

</div>
@endsection
