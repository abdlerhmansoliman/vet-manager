<template>
    <ClinicLayout :title="$t('Purchase Invoices')">
        <div class="space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Purchase Invoices') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Manage supplier invoices, receive stock batches, and track vendor payments.') }}
                    </p>
                </div>

                <Link
                    v-if="canManageBilling"
                    href="/portal/purchases/create"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('New Purchase Invoice') }}
                </Link>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Total Posted Purchases') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-stone-900 font-mono">
                        {{ stats.total_purchases }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Total Paid') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-emerald-700 font-mono">
                        {{ stats.total_paid }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Outstanding Balance') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-rose-600 font-mono">
                        {{ stats.total_unpaid }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Search') }}</label>
                    <input
                        v-model="filterForm.search"
                        type="search"
                        :placeholder="$t('Invoice #, supplier invoice #, or supplier name...')"
                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        @keydown.enter.prevent="applyFilters"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Supplier') }}</label>
                    <select
                        v-model="filterForm.supplier_id"
                        @change="applyFilters"
                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All Suppliers') }}</option>
                        <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">{{ sup.name }}</option>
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
                        <option value="cancelled">{{ $t('Cancelled') }}</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <select
                        v-model="filterForm.payment_status"
                        @change="applyFilters"
                        class="flex-1 rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('All Payments') }}</option>
                        <option value="unpaid">{{ $t('Unpaid') }}</option>
                        <option value="partial">{{ $t('Partial') }}</option>
                        <option value="paid">{{ $t('Paid') }}</option>
                    </select>
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-3 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
                    >
                        {{ $t('Reset') }}
                    </button>
                </div>
            </div>

            <!-- DataTable -->
            <DataTable
                :columns="columns"
                :rows="invoices"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'invoice_date'"
                :sort-dir="filters.sort_dir || 'desc'"
                :empty-text="$t('No purchase invoices found.')"
                compact
                @sort="handleSort"
            >
                <template #cell-invoice_number="{ row: inv }">
                    <Link :href="`/portal/purchases/${inv.id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                        {{ inv.invoice_number }}
                    </Link>
                    <span v-if="inv.supplier_invoice_number" class="block text-[11px] font-mono text-stone-400">
                        {{ inv.supplier_invoice_number }}
                    </span>
                </template>

                <template #cell-supplier_name="{ row: inv }">
                    <span class="font-semibold text-stone-900">{{ inv.supplier_name || '—' }}</span>
                </template>

                <template #cell-invoice_date="{ row: inv }">
                    <span class="font-mono text-stone-700">{{ inv.invoice_date }}</span>
                </template>

                <template #cell-total_amount="{ row: inv }">
                    <span class="font-mono font-bold text-stone-900">{{ inv.total_amount }} {{ currency }}</span>
                </template>

                <template #cell-paid_amount="{ row: inv }">
                    <span class="font-mono text-stone-700">{{ inv.paid_amount }} {{ currency }}</span>
                </template>

                <template #cell-status="{ row: inv }">
                    <div class="flex flex-wrap items-center gap-1">
                        <span
                            class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                            :class="statusBadgeClass(inv.status)"
                        >
                            {{ statusLabel(inv.status) }}
                        </span>
                        <span
                            v-if="inv.return_status === 'partial' || inv.return_status === 'full'"
                            class="px-2 py-0.5 rounded-md text-[10px] font-bold"
                            :class="inv.return_status === 'full' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800'"
                        >
                            {{ inv.return_status === 'full' ? $t('Fully Returned') : $t('Partially Returned') }}
                        </span>
                    </div>
                </template>

                <template #cell-payment_status="{ row: inv }">
                    <span
                        class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                        :class="paymentBadgeClass(inv.payment_status)"
                    >
                        {{ paymentStatusLabel(inv.payment_status) }}
                    </span>
                </template>

                <template #cell-actions="{ row: inv }">
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
                        <Link
                            :href="`/portal/purchases/${inv.id}`"
                            class="text-emerald-700 font-bold hover:underline"
                        >
                            {{ $t('View') }}
                        </Link>
                        <Link
                            v-if="canManageBilling && inv.status === 'draft'"
                            :href="`/portal/purchases/${inv.id}/edit`"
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
    stats: { type: Object, default: () => ({ total_purchases: '0.00', total_paid: '0.00', total_unpaid: '0.00' }) },
    suppliers: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    filters: { type: Object, default: () => ({}) },
    canManageBilling: { type: Boolean, default: false },
});

const filterForm = reactive({
    search: props.filters.search || '',
    supplier_id: props.filters.supplier_id || '',
    status: props.filters.status || '',
    payment_status: props.filters.payment_status || '',
    sort_by: props.filters.sort_by || 'invoice_date',
    sort_dir: props.filters.sort_dir || 'desc',
});

const columns = computed(() => [
    { key: 'invoice_number', label: trans('Invoice #'), sortable: true },
    { key: 'supplier_name', label: trans('Supplier') },
    { key: 'invoice_date', label: trans('Date'), sortable: true },
    { key: 'total_amount', label: trans('Total'), sortable: true },
    { key: 'paid_amount', label: trans('Paid'), sortable: true },
    { key: 'status', label: trans('Status'), sortable: true },
    { key: 'payment_status', label: trans('Payment'), sortable: true },
    { key: 'actions', label: trans('Actions'), align: 'end' },
]);

const applyFilters = () => {
    router.get(
        '/portal/purchases',
        {
            search: filterForm.search || undefined,
            supplier_id: filterForm.supplier_id || undefined,
            status: filterForm.status || undefined,
            payment_status: filterForm.payment_status || undefined,
            sort_by: filterForm.sort_by || undefined,
            sort_dir: filterForm.sort_dir || undefined,
        },
        { preserveState: true, preserveScroll: true }
    );
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.supplier_id = '';
    filterForm.status = '';
    filterForm.payment_status = '';
    applyFilters();
};

const handleSort = ({ key, dir }) => {
    filterForm.sort_by = key;
    filterForm.sort_dir = dir;
    applyFilters();
};

const statusBadgeClass = (s) => {
    if (s === 'posted') return 'bg-emerald-50 text-emerald-700';
    if (s === 'cancelled') return 'bg-rose-50 text-rose-700';
    return 'bg-amber-50 text-amber-800';
};

const paymentBadgeClass = (s) => {
    if (s === 'paid') return 'bg-emerald-50 text-emerald-700';
    if (s === 'partial') return 'bg-amber-50 text-amber-800';
    return 'bg-stone-100 text-stone-600';
};

const statusLabel = (s) => {
    if (s === 'posted') return trans('Posted');
    if (s === 'cancelled') return trans('Cancelled');
    return trans('Draft');
};

const paymentStatusLabel = (s) => {
    if (s === 'paid') return trans('Paid');
    if (s === 'partial') return trans('Partial');
    return trans('Unpaid');
};
</script>
