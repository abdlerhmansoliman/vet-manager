<template>
    <ClinicLayout :title="$t('Reproductive Cases')" :full-width="true">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Reproductive Cases') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Follicle tracking, insemination timing, and pregnancy monitoring across all species.') }}
                    </p>
                </div>

                <Link
                    href="/portal/reproductive/create"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition active:scale-95"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>{{ $t('New Reproductive Case') }}</span>
                </Link>
            </div>

            <!-- Interactive KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <button
                    type="button"
                    @click="applyQuickFilter({ due: 'today', status: '', pregnancy_status: '' })"
                    class="text-start p-4 rounded-2xl bg-white border transition shadow-2xs hover:border-emerald-300"
                    :class="filterForm.due === 'today' ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Due Today') }}</span>
                    <div class="mt-1 text-2xl font-extrabold text-emerald-700">{{ kpis.due_today ?? 0 }}</div>
                </button>

                <button
                    type="button"
                    @click="applyQuickFilter({ due: 'overdue', status: '', pregnancy_status: '' })"
                    class="text-start p-4 rounded-2xl bg-white border transition shadow-2xs hover:border-rose-300"
                    :class="filterForm.due === 'overdue' ? 'border-rose-500 ring-2 ring-rose-500/20' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Overdue Rechecks') }}</span>
                    <div class="mt-1 text-2xl font-extrabold text-rose-600">{{ kpis.overdue ?? 0 }}</div>
                </button>

                <button
                    type="button"
                    @click="applyQuickFilter({ status: 'monitoring', due: '', pregnancy_status: '' })"
                    class="text-start p-4 rounded-2xl bg-white border transition shadow-2xs hover:border-teal-300"
                    :class="filterForm.status === 'monitoring' ? 'border-teal-500 ring-2 ring-teal-500/20' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Active Monitoring') }}</span>
                    <div class="mt-1 text-2xl font-extrabold text-teal-700">{{ kpis.active_monitoring ?? 0 }}</div>
                </button>

                <button
                    type="button"
                    @click="applyQuickFilter({ status: 'pregnant', due: '', pregnancy_status: '' })"
                    class="text-start p-4 rounded-2xl bg-white border transition shadow-2xs hover:border-emerald-300"
                    :class="filterForm.status === 'pregnant' ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Confirmed Pregnant') }}</span>
                    <div class="mt-1 text-2xl font-extrabold text-stone-900">{{ kpis.confirmed_pregnant ?? 0 }}</div>
                </button>
            </div>

            <!-- Filter Bar -->
            <div class="p-4 rounded-2xl bg-white border border-stone-200 shadow-2xs">
                <form @submit.prevent="submitFilters" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                    <div class="lg:col-span-2">
                        <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Search') }}</label>
                        <input
                            v-model="filterForm.search"
                            type="text"
                            :placeholder="$t('Case #, patient, owner, or sire...')"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Next Visit') }}</label>
                        <select
                            v-model="filterForm.due"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="">{{ $t('All') }}</option>
                            <option value="today">{{ $t('Due Today') }}</option>
                            <option value="overdue">{{ $t('Overdue Rechecks') }}</option>
                            <option value="upcoming">{{ $t('Upcoming') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Status') }}</label>
                        <select
                            v-model="filterForm.status"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="">{{ $t('All') }}</option>
                            <option v-for="opt in CASE_STATUSES" :key="opt.value" :value="opt.value">
                                {{ $t(opt.label) }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Cycle Type') }}</label>
                        <select
                            v-model="filterForm.cycle_type"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="">{{ $t('All') }}</option>
                            <option v-for="opt in CYCLE_TYPES" :key="opt.value" :value="opt.value">
                                {{ $t(opt.label) }}
                            </option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="submit"
                            class="flex-1 px-3 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                        >
                            {{ $t('Filter') }}
                        </button>
                        <button
                            type="button"
                            @click="clearFilters"
                            class="px-3 py-2 rounded-xl text-xs font-semibold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
                        >
                            {{ $t('Reset') }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div v-if="reproductiveCases.length === 0" class="py-14 text-center text-stone-500">
                    <p class="text-sm font-semibold">{{ $t('No reproductive cases match the current filters.') }}</p>
                    <Link
                        href="/portal/reproductive/create"
                        class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                    >
                        {{ $t('New Reproductive Case') }}
                    </Link>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-200 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase tracking-wider text-[10px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Case #') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Patient') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Owner') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Cycle Type') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Status') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Pregnancy Check') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Sire / Stallion') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Next Visit') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Expected Delivery Date') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="rc in reproductiveCases" :key="rc.id" class="hover:bg-stone-50/70 transition">
                                <td class="px-4 py-3 font-mono font-bold text-stone-900 whitespace-nowrap">
                                    <Link :href="`/portal/reproductive/${rc.id}`" class="hover:text-emerald-700">
                                        {{ rc.case_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3">
                                    <Link
                                        v-if="rc.patient"
                                        :href="`/portal/patients/${rc.patient.id}`"
                                        class="font-bold text-stone-900 hover:text-emerald-700"
                                    >
                                        {{ rc.patient.name_or_tag }}
                                    </Link>
                                    <span class="ms-1.5 px-1.5 py-0.5 rounded bg-stone-100 text-stone-600 text-[10px] capitalize">
                                        {{ rc.patient?.species || '—' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-stone-700">
                                    <div class="font-semibold">{{ rc.patient?.client?.name || '—' }}</div>
                                    <div class="text-[10px] text-stone-500">{{ rc.patient?.client?.phone_primary || '' }}</div>
                                </td>
                                <td class="px-4 py-3 text-stone-700">
                                    {{ $t(labelFor(CYCLE_TYPES, rc.cycle_type)) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-stone-100 text-stone-800">
                                        {{ $t(labelFor(CASE_STATUSES, rc.status)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        v-if="rc.latest_pregnancy_status"
                                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                        :class="rc.latest_pregnancy_status === 'pregnant' ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-600'"
                                    >
                                        {{ $t(labelFor(PREGNANCY_CHECKS, rc.latest_pregnancy_status)) }}
                                    </span>
                                    <span v-else class="text-stone-400">—</span>
                                </td>
                                <td class="px-4 py-3 text-stone-700">
                                    {{ rc.sire_name || rc.sire_patient?.name_or_tag || '—' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        v-if="rc.next_visit_date"
                                        class="font-semibold"
                                        :class="nextVisitClass(rc.next_visit_date)"
                                    >
                                        {{ rc.next_visit_date }}
                                    </span>
                                    <span v-else class="text-stone-400">—</span>
                                </td>
                                <td class="px-4 py-3 text-stone-700 whitespace-nowrap">
                                    {{ rc.expected_delivery_date || '—' }}
                                </td>
                                <td class="px-4 py-3 text-end whitespace-nowrap space-x-2 rtl:space-x-reverse">
                                    <Link
                                        :href="`/portal/reproductive/${rc.id}`"
                                        class="px-2.5 py-1 rounded-lg font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition"
                                    >
                                        {{ $t('Open') }}
                                    </Link>
                                    <a
                                        :href="`/portal/reproductive/${rc.id}/pdf`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="px-2.5 py-1 rounded-lg font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 transition"
                                    >
                                        PDF
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { CASE_STATUSES, CYCLE_TYPES, PREGNANCY_CHECKS, labelFor } from '@/utils/reproductiveOptions';

const props = defineProps({
    reproductiveCases: {
        type: Array,
        default: () => [],
    },
    kpis: {
        type: Object,
        default: () => ({ due_today: 0, overdue: 0, active_monitoring: 0, confirmed_pregnant: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const filterForm = reactive({
    search: props.filters.search || '',
    due: props.filters.due || '',
    status: props.filters.status || '',
    cycle_type: props.filters.cycle_type || '',
    pregnancy_status: props.filters.pregnancy_status || '',
});

const submitFilters = () => {
    router.get('/portal/reproductive', filterForm, {
        preserveState: true,
        replace: true,
    });
};

const applyQuickFilter = (overrides) => {
    Object.assign(filterForm, overrides);
    submitFilters();
};

const clearFilters = () => {
    filterForm.search = '';
    filterForm.due = '';
    filterForm.status = '';
    filterForm.cycle_type = '';
    filterForm.pregnancy_status = '';
    submitFilters();
};

const nextVisitClass = (dateStr) => {
    const today = new Date().toISOString().slice(0, 10);
    if (dateStr < today) {
        return 'text-rose-600';
    }
    if (dateStr === today) {
        return 'text-emerald-700';
    }
    return 'text-stone-700';
};
</script>
