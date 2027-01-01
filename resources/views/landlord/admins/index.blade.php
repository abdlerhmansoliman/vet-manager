@extends('layouts.landlord')

@section('content')
<div class="space-y-6">
    <section class="bg-white border border-[#e2e8f0] rounded-xl p-6 shadow-2xs flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('landlord.dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#475569] hover:text-[#0d9488]">
                <span class="material-symbols-outlined text-[14px] rtl:rotate-180">arrow_back</span>
                <span>{{ __('Back to Clinics Console') }}</span>
            </a>
            <h1 class="text-2xl font-bold text-[#0f172a] tracking-tight mt-1">{{ __('Central Administrators') }}</h1>
            <p class="text-sm text-[#475569] mt-0.5">{{ __('Manage central platform administrator accounts, roles, and access status.') }}</p>
        </div>

        <a href="{{ route('landlord.admins.create') }}"
           id="btn-add-central-admin"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold text-white bg-[#0d9488] hover:bg-[#0faa9c] shadow-xs transition-colors">
            <span class="material-symbols-outlined text-[18px]">person_add</span>
            <span>{{ __('Add Central Admin') }}</span>
        </a>
    </section>

    <section class="bg-white border border-[#e2e8f0] rounded-xl shadow-2xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#f1f5f9] flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-1.5 flex-wrap">
                <a href="{{ route('landlord.admins.index', ['role' => 'all', 'search' => $searchQuery]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ $currentRole === 'all' ? 'bg-[#0d9488] text-white' : 'bg-[#f1f5f9] text-[#475569] hover:text-[#0f172a]' }}">
                    {{ __('All Roles') }}
                </a>
                @foreach ($roles as $role)
                    <a href="{{ route('landlord.admins.index', ['role' => $role->value, 'search' => $searchQuery]) }}"
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ $currentRole === $role->value ? 'bg-[#0d9488] text-white' : 'bg-[#f1f5f9] text-[#475569] hover:text-[#0f172a]' }}">
                        {{ $role->label() }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('landlord.admins.index') }}" class="flex items-center gap-2 flex-wrap">
                <input type="hidden" name="role" value="{{ $currentRole }}">
                <div class="relative">
                    <span class="material-symbols-outlined text-[#94a3b8] text-[16px] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                    <input type="text" name="search" value="{{ $searchQuery }}" placeholder="{{ __('Search by name or email...') }}"
                           class="ps-9 pe-3 py-2 rounded-xl bg-[#f8fafc] border border-[#e2e8f0] text-[#0f172a] placeholder-[#94a3b8] text-xs focus:border-[#0d9488] focus:ring-0 w-56">
                </div>
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#0d9488] hover:bg-[#0faa9c] text-white text-xs font-semibold transition-colors cursor-pointer">
                    {{ __('Filter') }}
                </button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse">
                <thead>
                    <tr class="border-b border-[#e2e8f0] bg-[#f8fafc] text-[11px] font-semibold text-[#475569] uppercase tracking-wider">
                        <th class="py-3.5 px-6">{{ __('Administrator') }}</th>
                        <th class="py-3.5 px-6">{{ __('Role') }}</th>
                        <th class="py-3.5 px-6">{{ __('Status') }}</th>
                        <th class="py-3.5 px-6">{{ __('Last Login') }}</th>
                        <th class="py-3.5 px-6 text-end">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9] text-sm">
                    @forelse ($admins as $item)
                        @php
                            $isSelf = auth('landlord')->id() === $item->id;
                            $isLastSuperAdmin = $item->role->isSuperAdmin() && $item->is_active && $activeSuperAdminCount <= 1;
                        @endphp
                        <tr class="hover:bg-[#f8fafc] transition-colors">
                            <td class="py-4 px-6">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[#0f172a]">{{ $item->name }}</span>
                                    @if ($isSelf)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#0d9488]/10 text-[#0d9488]">{{ __('You') }}</span>
                                    @endif
                                </div>
                                <div class="text-xs text-[#475569] font-mono">{{ $item->email }}</div>
                            </td>
                            <td class="py-4 px-6">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#f1f5f9] text-[#0f172a]">
                                    {{ $item->role->label() }}
                                </span>
                            </td>
                            <td class="py-4 px-6">
                                @if ($item->is_active)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#ecfdf5] text-[#047857]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>{{ __('Active') }}
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-[#f1f5f9] text-[#475569]">{{ __('Inactive') }}</span>
                                @endif
                            </td>
                            <td class="py-4 px-6 font-mono text-xs text-[#475569]">
                                {{ $item->last_login_at?->format('Y-m-d H:i') ?? __('Never') }}
                            </td>
                            <td class="py-4 px-6 text-end text-xs">
                                <div class="flex items-center justify-end gap-3">
                                    <a href="{{ route('landlord.admins.edit', $item) }}" class="text-[#0d9488] hover:underline font-semibold">{{ __('Edit') }}</a>

                                    @if (! $isSelf && ! $isLastSuperAdmin)
                                        <form action="{{ route('landlord.admins.toggle', $item) }}" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="text-[#475569] hover:text-[#0f172a] font-semibold cursor-pointer">
                                                {{ $item->is_active ? __('Deactivate') : __('Activate') }}
                                            </button>
                                        </form>

                                        <form action="{{ route('landlord.admins.destroy', $item) }}" method="POST" class="inline"
                                              onsubmit="return confirm('{{ __('Are you sure you want to delete administrator :name?', ['name' => $item->name]) }}');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[#dc2626] hover:underline font-semibold cursor-pointer">
                                                {{ __('Delete') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-10 text-center text-[#475569] text-sm">{{ __('No central administrators found.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
