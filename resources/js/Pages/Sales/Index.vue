<template>
    <ClinicLayout :title="$t('Sales Invoices')">
        <div class="space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Sales Invoices') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Bill clinical cases, administered doses, medical services, and take-home pharmacy medications.') }}
                    </p>
                </div>

                <div v-if="canManageBilling" class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    <Link
                        href="/portal/sales/pharmacy/create"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                    >
                        + {{ $t('Pharmacy Sale') }}
                    </Link>
                    <Link
                        href="/portal/sales/create"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-stone-800 bg-white border border-stone-200 hover:bg-stone-50 shadow-2xs transition"
                    >
                        + {{ $t('Clinical Invoice') }}
                    </Link>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Total Posted Sales') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-stone-900 font-mono">
                        {{ stats.total_sales }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Total Collected') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-emerald-700 font-mono">
                        {{ stats.total_paid }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Outstanding Receivables') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-rose-600 font-mono">
                        {{ stats.total_unpaid }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
            </div>

            <!-- Cases Pending Billing Queue -->
            <div v-if="unbilledCases.length > 0" class="bg-amber-50/70 rounded-2xl border border-amber-200/80 p-4 sm:p-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-xs sm:text-sm font-extrabold text-amber-950">
                            {{ $t('Cases Pending Billing') }} ({{ unbilledCases.length }})
                        </h2>
                        <p class="text-[11px] text-amber-800/80">
                            {{ $t('Only cases with unbilled administered doses or completed services appear here.') }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div
                        v-for="c in unbilledCases"
                        :key="c.id"
                        class="bg-white rounded-xl border border-amber-200/80 p-3.5 flex items-center justify-between gap-3 shadow-2xs"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-xs text-stone-900">{{ c.case_number }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                    {{ c.unbilled_items_count }} {{ $t('unbilled') }}
                                </span>
                            </div>
                            <div class="text-xs font-bold text-stone-800 truncate mt-1">
                                {{ c.patient_name }} &bull; <span class="font-normal text-stone-500">{{ c.client_name }}</span>
                            </div>
                            <div class="text-[11px] text-stone-500 mt-0.5">
                                {{ c.unbilled_doses_count }} {{ $t('doses') }} &bull; {{ c.unbilled_tasks_count }} {{ $t('services') }}
                            </div>
                        </div>

                        <Link
                            v-if="canManageBilling"
                            :href="`/portal/sales/create?case_id=${c.id}`"
                            class="shrink-0 px-3 py-1.5 rounded-lg text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                        >
                            {{ $t('Bill Case') }}
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Search') }}</label>
                    <input
                        v-model="filterForm.search"
                        type="search"
                        :placeholder="$t('Invoice #, client, patient, or case #...')"
                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        @keydown.enter.prevent="applyFilters"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Sale Type') }}</label>
                    <select
                        v-model="filterForm.sale_type"
                        @change="applyFilters"
                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All Types') }}</option>
                        <option value="clinical">{{ $t('Clinical') }}</option>
                        <option value="pharmacy">{{ $t('Pharmacy') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Client') }}</label>
                    <select
                        v-model="filterForm.client_id"
                        @change="applyFilters"
                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All Clients') }}</option>
                        <option v-for="cl in clients" :key="cl.id" :value="cl.id">{{ cl.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Status') }}</label>
                    <select
                        v-model="filterForm.status"
                        @change="applyFilters"
                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All') }}</option>
                        <option value="draft">{{ $t('Draft') }}</option>
                        <option value="posted">{{ $t('Posted') }}</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <select
                        v-model="filterForm.payment_status"
                        @change="applyFilters"
                        class="flex-1 rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All Payments') }}</option>
                        <option value="paid">{{ $t('Paid') }}</option>
                        <option value="partial">{{ $t('Partial') }}</option>
                        <option value="unpaid">{{ $t('Unpaid') }}</option>
                    </select>
                    <button
                        type="button"
                        @click="applyFilters"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold bg-stone-900 text-white hover:bg-stone-800 transition"
                    >
                        {{ $t('Filter') }}
                    </button>
                </div>
            </div>

            <!-- Table -->
            <DataTable
                :columns="columns"
                :rows="invoices"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'invoice_date'"
                :sort-dir="filters.sort_dir || 'desc'"
                compact
                @sort="handleSort"
            >
                <template #cell-invoice_number="{ row: inv }">
                    <div class="flex flex-col gap-1">
                        <Link :href="`/portal/sales/${inv.id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                            {{ inv.invoice_number }}
                        </Link>
                        <span
                            class="self-start px-2 py-0.5 rounded-md text-[10px] font-bold"
                            :class="inv.sale_type === 'pharmacy' ? 'bg-teal-50 text-teal-800 border border-teal-200' : 'bg-sky-50 text-sky-800 border border-sky-200'"
                        >
                            {{ inv.sale_type === 'pharmacy' ? $t('Pharmacy') : $t('Clinical') }}
                        </span>
                    </div>
                </template>

                <template #cell-client_name="{ row: inv }">
                    <div class="font-bold text-stone-900">{{ inv.display_customer_name || inv.client_name || $t('Walk-in Customer') }}</div>
                    <div v-if="inv.customer_phone && !inv.client_id" class="text-[11px] font-mono text-stone-500">
                        {{ inv.customer_phone }}
                    </div>
                    <div v-if="inv.patient_name || inv.case_number" class="text-[11px] text-stone-500">
                        {{ inv.patient_name }}
                        <span v-if="inv.case_number" class="font-mono ms-1">({{ inv.case_number }})</span>
                    </div>
                </template>

                <template #cell-invoice_date="{ row: inv }">
                    <span class="font-mono text-stone-700">{{ inv.invoice_date }}</span>
                </template>

                <template #cell-total_amount="{ row: inv }">
                    <span class="font-mono font-bold text-stone-900">{{ inv.total_amount }} {{ currency }}</span>
                </template>

                <template #cell-paid_amount="{ row: inv }">
                    <span class="font-mono text-emerald-700 font-semibold">{{ inv.paid_amount }} {{ currency }}</span>
                </template>

                <template #cell-status="{ row: inv }">
                    <span
                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="inv.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                    >
                        {{ inv.status === 'posted' ? $t('Posted') : $t('Draft') }}
                    </span>
                </template>

                <template #cell-payment_status="{ row: inv }">
                    <span
                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="inv.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : inv.payment_status === 'partial' ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-600'"
                    >
                        {{ inv.payment_status === 'paid' ? $t('Paid') : inv.payment_status === 'partial' ? $t('Partial') : $t('Unpaid') }}
                    </span>
                </template>

                <template #cell-actions="{ row: inv }">
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
                        <Link :href="`/portal/sales/${inv.id}`" class="text-emerald-700 font-bold hover:underline">
                            {{ $t('View') }}
                        </Link>
                        <Link
                            v-if="canManageBilling && inv.status === 'draft'"
                            :href="`/portal/sales/${inv.id}/edit`"
                            class="text-stone-700 font-bold hover:underline"
                        >
                            {{ $t('Edit') }}
                        </Link>
                    </div>
                </template>
            </DataTable>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import DataTable from '@/Components/DataTable.vue';

const props = defineProps({
    invoices: { type: Array, default: () => [] },
    pagination: { type: Object, default: null },
    stats: { type: Object, default: () => ({ total_sales: '0.00', total_paid: '0.00', total_unpaid: '0.00' }) },
    unbilledCases: { type: Array, default: () => [] },
    clients: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    filters: { type: Object, default: () => ({}) },
    canManageBilling: { type: Boolean, default: false },
});

const filterForm = reactive({
    search: props.filters?.search || '',
    sale_type: props.filters?.sale_type || '',
    client_id: props.filters?.client_id || '',
    status: props.filters?.status || '',
    payment_status: props.filters?.payment_status || '',
});

const columns = computed(() => [
    { key: 'invoice_number', label: trans('Invoice #'), sortable: true },
    { key: 'client_name', label: trans('Client & Case') },
    { key: 'invoice_date', label: trans('Date'), sortable: true },
    { key: 'total_amount', label: trans('Total'), sortable: true },
    { key: 'paid_amount', label: trans('Paid'), sortable: true },
    { key: 'status', label: trans('Status'), sortable: true },
    { key: 'payment_status', label: trans('Payment'), sortable: true },
    { key: 'actions', label: trans('Actions'), align: 'end' },
]);

const applyFilters = () => {
    router.get('/portal/sales', {
        search: filterForm.search || undefined,
        sale_type: filterForm.sale_type || undefined,
        client_id: filterForm.client_id || undefined,
        status: filterForm.status || undefined,
        payment_status: filterForm.payment_status || undefined,
        sort_by: props.filters?.sort_by || undefined,
        sort_dir: props.filters?.sort_dir || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const handleSort = ({ key, dir }) => {
    router.get('/portal/sales', {
        ...filterForm,
        sort_by: key,
        sort_dir: dir,
    }, { preserveState: true, preserveScroll: true });
};
</script>
