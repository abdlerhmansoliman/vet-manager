<template>
    <ClinicLayout :title="$t('Medication Record (MAR)')">
        <div class="space-y-6">
            <!-- Header & Scope Toggle -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Medication Record (MAR)') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Clinic-wide overview of prescribed medication courses, schedules, and prescribers. Click any row to open its case medication schedule.') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="inline-flex rounded-xl bg-stone-100 p-1 border border-stone-200">
                        <button
                            type="button"
                            @click="applyFilter({ scope: 'mine' })"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                            :class="filters.scope === 'mine' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-stone-600 hover:text-stone-900'"
                        >
                            {{ $t('My Cases') }}
                        </button>
                        <button
                            type="button"
                            @click="applyFilter({ scope: 'all' })"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                            :class="filters.scope === 'all' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-stone-600 hover:text-stone-900'"
                        >
                            {{ $t('All Clinic') }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- KPI Summary Cards (Click to Quick-Filter) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <button
                    type="button"
                    @click="applyFilter({ status: 'active', due_filter: 'all' })"
                    class="text-start p-4 rounded-2xl bg-white border transition hover:border-emerald-300 shadow-2xs cursor-pointer"
                    :class="filters.status === 'active' && filters.due_filter === 'all' ? 'border-emerald-400 ring-2 ring-emerald-500/10' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500 block">
                        {{ $t('Active Courses') }}
                    </span>
                    <span class="mt-1.5 text-2xl font-extrabold font-mono text-emerald-700 block">
                        {{ stats.active_courses }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="applyFilter({ status: 'active', due_filter: 'overdue' })"
                    class="text-start p-4 rounded-2xl border transition shadow-2xs cursor-pointer"
                    :class="[
                        stats.overdue_doses > 0 ? 'bg-rose-50/70 hover:border-rose-300' : 'bg-white hover:border-stone-300',
                        filters.due_filter === 'overdue' ? 'border-rose-400 ring-2 ring-rose-500/15' : (stats.overdue_doses > 0 ? 'border-rose-200' : 'border-stone-200'),
                    ]"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider block" :class="stats.overdue_doses > 0 ? 'text-rose-700' : 'text-stone-500'">
                        {{ $t('Overdue Doses') }}
                    </span>
                    <span class="mt-1.5 text-2xl font-extrabold font-mono block" :class="stats.overdue_doses > 0 ? 'text-rose-700' : 'text-stone-700'">
                        {{ stats.overdue_doses }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="applyFilter({ status: 'active', due_filter: 'due_today' })"
                    class="text-start p-4 rounded-2xl border transition shadow-2xs cursor-pointer"
                    :class="[
                        stats.due_today_doses > 0 ? 'bg-amber-50/70 hover:border-amber-300' : 'bg-white hover:border-stone-300',
                        filters.due_filter === 'due_today' ? 'border-amber-400 ring-2 ring-amber-500/15' : (stats.due_today_doses > 0 ? 'border-amber-200' : 'border-stone-200'),
                    ]"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider block" :class="stats.due_today_doses > 0 ? 'text-amber-800' : 'text-stone-500'">
                        {{ $t('Due Today') }}
                    </span>
                    <span class="mt-1.5 text-2xl font-extrabold font-mono block" :class="stats.due_today_doses > 0 ? 'text-amber-800' : 'text-stone-700'">
                        {{ stats.due_today_doses }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="applyFilter({ status: 'completed', due_filter: 'all' })"
                    class="text-start p-4 rounded-2xl bg-white border transition hover:border-stone-300 shadow-2xs cursor-pointer"
                    :class="filters.status === 'completed' ? 'border-emerald-400 ring-2 ring-emerald-500/10' : 'border-stone-200'"
                >
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500 block">
                        {{ $t('Completed Courses') }}
                    </span>
                    <span class="mt-1.5 text-2xl font-extrabold font-mono text-stone-800 block">
                        {{ stats.completed_courses }}
                    </span>
                </button>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                    <!-- Search -->
                    <div class="lg:col-span-4 relative">
                        <svg class="w-4 h-4 text-stone-400 absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input
                            v-model="searchInput"
                            type="search"
                            :placeholder="$t('Search by patient, case number, medication, or prescriber...')"
                            class="w-full ps-9 pe-3 py-2 rounded-xl border border-stone-200 bg-stone-50/50 text-xs font-medium text-stone-800 focus:bg-white focus:border-emerald-500 focus:outline-none transition"
                        />
                    </div>

                    <!-- Status Select -->
                    <div class="lg:col-span-2">
                        <select
                            :value="filters.status"
                            @change="applyFilter({ status: $event.target.value })"
                            class="w-full rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="active">{{ $t('Active') }}</option>
                            <option value="all">{{ $t('All Statuses') }}</option>
                            <option value="completed">{{ $t('Completed') }}</option>
                            <option value="discontinued">{{ $t('Discontinued') }}</option>
                        </select>
                    </div>

                    <!-- Due Filter Select -->
                    <div class="lg:col-span-2">
                        <select
                            :value="filters.due_filter"
                            @change="applyFilter({ due_filter: $event.target.value })"
                            class="w-full rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="all">{{ $t('All Schedules') }}</option>
                            <option value="overdue">{{ $t('Overdue Only') }}</option>
                            <option value="due_today">{{ $t('Due Today') }}</option>
                        </select>
                    </div>

                    <!-- Prescriber Select -->
                    <div class="lg:col-span-3">
                        <select
                            :value="filters.prescriber_id"
                            @change="applyFilter({ prescriber_id: $event.target.value })"
                            class="w-full rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="all">{{ $t('All Prescribers') }}</option>
                            <option v-for="doc in prescribers" :key="doc.id" :value="doc.id">
                                {{ doc.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Reset -->
                    <div class="lg:col-span-1 flex justify-end">
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="resetFilters"
                            class="w-full lg:w-auto px-3 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition cursor-pointer whitespace-nowrap"
                        >
                            {{ $t('Reset Filters') }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Spreadsheet DataTable -->
            <DataTable
                :columns="columns"
                :rows="orders"
                :pagination="pagination"
                :sort-by="filters.sort_by"
                :sort-dir="filters.sort_dir"
                :empty-text="$t('No medication courses match your current filters.')"
                clickable-row
                compact
                @sort="handleSort"
                @row-click="openCaseMedications"
            >
                <template #cell-patient_name="{ row }">
                    <div class="min-w-[150px] space-y-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-extrabold text-stone-900">
                                {{ row.patient_name || '—' }}
                            </span>
                            <span v-if="row.patient_species" class="text-[11px] text-stone-500">
                                ({{ $t(row.patient_species) }})
                            </span>
                        </div>
                        <div>
                            <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                {{ row.case_number || '—' }}
                            </span>
                        </div>
                    </div>
                </template>

                <template #cell-product_name="{ row }">
                    <div class="min-w-[170px] space-y-1">
                        <div class="font-bold text-stone-900">
                            {{ row.product_name || '—' }}
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-stone-100 text-stone-800 border border-stone-200">
                                {{ row.dose_amount_base_units }} {{ row.base_unit || '' }}
                            </span>
                            <span
                                v-if="row.route"
                                class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase bg-sky-50 text-sky-800 border border-sky-200"
                            >
                                {{ row.route }}
                            </span>
                        </div>
                    </div>
                </template>

                <template #cell-frequency="{ row }">
                    <span class="font-semibold text-stone-700 whitespace-nowrap">
                        {{ frequencyLabel(row.frequency) }}
                    </span>
                </template>

                <template #cell-started_at="{ row }">
                    <div class="min-w-[170px] space-y-1">
                        <div class="flex items-center gap-1.5 font-mono text-[11px] font-semibold text-stone-800 whitespace-nowrap">
                            <span>{{ formatDate(row.started_at) }}</span>
                            <span class="text-stone-400 inline-block rtl:rotate-180">&rarr;</span>
                            <span>{{ formatDate(row.ends_at) }}</span>
                        </div>
                        <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold bg-stone-100 text-stone-600">
                            {{ durationLabel(row.duration_days) }}
                        </span>
                    </div>
                </template>

                <template #cell-progress="{ row }">
                    <div class="min-w-[140px] space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <span class="font-mono font-bold text-stone-800">
                                {{ row.administered_count }} / {{ row.total_doses }}
                            </span>
                            <span
                                v-if="row.overdue_count > 0"
                                class="px-1.5 py-0.5 rounded-md text-[10px] font-extrabold bg-rose-100 text-rose-800"
                            >
                                {{ $t(':count overdue', { count: row.overdue_count }) }}
                            </span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-stone-100 overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all"
                                :class="row.overdue_count > 0 ? 'bg-rose-500' : 'bg-emerald-600'"
                                :style="{ width: `${progressPercent(row)}%` }"
                            />
                        </div>
                        <div v-if="row.next_due_at && row.status === 'active'" class="text-[10px] text-stone-500 font-mono">
                            {{ $t('Next due:') }} {{ formatDateTime(row.next_due_at) }}
                        </div>
                    </div>
                </template>

                <template #cell-prescribed_by_name="{ row }">
                    <span class="font-semibold text-stone-700 whitespace-nowrap">
                        {{ row.prescribed_by_name || $t('Unassigned') }}
                    </span>
                </template>

                <template #cell-status="{ row }">
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap"
                            :class="statusBadgeClass(row.status)"
                        >
                            {{ statusLabel(row.status) }}
                        </span>
                        <span class="text-stone-400 inline-block rtl:rotate-180">&rarr;</span>
                    </div>
                </template>
            </DataTable>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import DataTable from '@/Components/DataTable.vue';

const props = defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
    pagination: {
        type: Object,
        default: null,
    },
    stats: {
        type: Object,
        default: () => ({
            active_courses: 0,
            overdue_doses: 0,
            due_today_doses: 0,
            completed_courses: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            status: 'active',
            scope: 'all',
            due_filter: 'all',
            prescriber_id: 'all',
            sort_by: 'started_at',
            sort_dir: 'desc',
        }),
    },
    prescribers: {
        type: Array,
        default: () => [],
    },
});

const searchInput = ref(props.filters.search || '');
let searchDebounce = null;

watch(
    () => props.filters.search,
    (val) => {
        if ((val || '') !== searchInput.value) {
            searchInput.value = val || '';
        }
    }
);

watch(searchInput, (val) => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        if ((val || '') !== (props.filters.search || '')) {
            applyFilter({ search: val || '' });
        }
    }, 300);
});

const columns = computed(() => [
    { key: 'patient_name', label: trans('Case / Patient'), sortable: true },
    { key: 'product_name', label: trans('Medication & Dose'), sortable: true },
    { key: 'frequency', label: trans('Frequency'), sortable: true },
    { key: 'started_at', label: trans('From → To'), sortable: true },
    { key: 'progress', label: trans('Progress'), sortable: false },
    { key: 'prescribed_by_name', label: trans('Prescribed By'), sortable: true },
    { key: 'status', label: trans('Status'), sortable: true },
]);

const hasActiveFilters = computed(() => {
    return (
        Boolean(props.filters.search) ||
        props.filters.status !== 'active' ||
        props.filters.due_filter !== 'all' ||
        props.filters.prescriber_id !== 'all'
    );
});

const applyFilter = (patch) => {
    const query = {
        ...props.filters,
        ...patch,
    };
    router.get('/portal/medication-record', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    searchInput.value = '';
    applyFilter({
        search: '',
        status: 'active',
        due_filter: 'all',
        prescriber_id: 'all',
        sort_by: 'started_at',
        sort_dir: 'desc',
    });
};

const handleSort = ({ key, dir }) => {
    applyFilter({ sort_by: key, sort_dir: dir });
};

const openCaseMedications = (row) => {
    if (!row?.case_id) return;
    router.visit(`/portal/cases/${row.case_id}?tab=medications`);
};

const FREQUENCY_MAP = {
    once: 'Single Dose',
    q6h: 'Every 6h (4x/day)',
    q8h: 'Every 8h (3x/day)',
    q12h: 'Every 12h (2x/day)',
    q24h: 'Once Daily',
    q48h: 'Every 48h',
};

const frequencyLabel = (freq) => (FREQUENCY_MAP[freq] ? trans(FREQUENCY_MAP[freq]) : freq || '—');

const durationLabel = (days) => {
    const count = Number(days) || 1;
    return count === 1 ? trans('1 day') : trans(':days days', { days: count });
};

const progressPercent = (row) => {
    const total = Number(row.total_doses) || 0;
    if (total <= 0) return 0;
    const administered = Number(row.administered_count) || 0;
    return Math.min(100, Math.round((administered / total) * 100));
};

const statusBadgeClass = (status) => {
    if (status === 'completed') return 'bg-emerald-100 text-emerald-800';
    if (status === 'discontinued') return 'bg-stone-200 text-stone-700';
    return 'bg-teal-100 text-teal-800';
};

const statusLabel = (status) => {
    if (status === 'completed') return trans('Completed');
    if (status === 'discontinued') return trans('Discontinued');
    return trans('Active');
};

const formatDate = (iso) => {
    if (!iso) return '—';
    const dt = new Date(iso);
    if (Number.isNaN(dt.getTime())) return '—';
    return dt.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const formatDateTime = (iso) => {
    if (!iso) return '—';
    const dt = new Date(iso);
    if (Number.isNaN(dt.getTime())) return '—';
    return dt.toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>
