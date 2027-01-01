<template>
    <ClinicLayout :title="$t('Purchase Returns')">
        <div class="space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Purchase Returns') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Manage supplier returns, credit offsets, and vendor refunds.') }}
                    </p>
                </div>

                <Link
                    v-if="canManageBilling"
                    href="/portal/purchase-returns/create"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('New Purchase Return') }}
                </Link>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Total Posted Returns') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-stone-900 font-mono">
                        {{ stats.total_returns }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Credit Applied to Invoices') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-sky-700 font-mono">
                        {{ stats.credit_applied }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
                    </div>
                </div>
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Pending Supplier Refunds') }}</span>
                    <div class="mt-1 text-xl font-extrabold text-amber-700 font-mono">
                        {{ stats.pending_refunds }} <span class="text-xs font-semibold text-stone-500">{{ currency }}</span>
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
                        :placeholder="$t('Return #, invoice #, or supplier...')"
                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                        @keydown.enter.prevent="applyFilters"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Supplier') }}</label>
                    <select v-model="filterForm.supplier_id" @change="applyFilters" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All Suppliers') }}</option>
                        <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">{{ sup.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Mode') }}</label>
                    <select v-model="filterForm.return_mode" @change="applyFilters" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All') }}</option>
                        <option value="invoice_linked">{{ $t('Invoice-Linked') }}</option>
                        <option value="standalone">{{ $t('Standalone') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Status') }}</label>
                    <select v-model="filterForm.status" @change="applyFilters" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All') }}</option>
                        <option value="draft">{{ $t('Draft') }}</option>
                        <option value="posted">{{ $t('Posted') }}</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <select v-model="filterForm.payment_status" @change="applyFilters" class="flex-1 rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All Refunds') }}</option>
                        <option value="unpaid">{{ $t('Unpaid') }}</option>
                        <option value="partial">{{ $t('Partial') }}</option>
                        <option value="paid">{{ $t('Paid') }}</option>
                    </select>
                    <button type="button" @click="resetFilters" class="px-3 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200">
                        {{ $t('Reset') }}
                    </button>
                </div>
            </div>

            <!-- DataTable -->
            <DataTable
                :columns="columns"
                :rows="returns"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'return_date'"
                :sort-dir="filters.sort_dir || 'desc'"
                :empty-text="$t('No purchase returns found.')"
                compact
                @sort="handleSort"
            >
                <template #cell-return_number="{ row: r }">
                    <Link :href="`/portal/purchase-returns/${r.id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                        {{ r.return_number }}
                    </Link>
                    <span v-if="r.purchase_invoice_number" class="block text-[11px] font-mono text-stone-400">
                        {{ r.purchase_invoice_number }}
                    </span>
                </template>

                <template #cell-return_mode="{ row: r }">
                    <span
                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="r.return_mode === 'invoice_linked' ? 'bg-sky-50 text-sky-700' : 'bg-stone-100 text-stone-700'"
                    >
                        {{ r.return_mode === 'invoice_linked' ? $t('Invoice-Linked') : $t('Standalone') }}
                    </span>
                </template>

                <template #cell-total_amount="{ row: r }">
                    <span class="font-mono font-bold text-stone-900">{{ r.total_amount }} {{ currency }}</span>
                </template>

                <template #cell-refundable_amount="{ row: r }">
                    <span class="font-mono text-stone-700">{{ r.refundable_amount }} {{ currency }}</span>
                </template>

                <template #cell-status="{ row: r }">
                    <span
                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="r.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                    >
                        {{ r.status === 'posted' ? $t('Posted') : $t('Draft') }}
                    </span>
                </template>

                <template #cell-payment_status="{ row: r }">
                    <span
                        class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="r.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : r.payment_status === 'partial' ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-600'"
                    >
                        {{ r.payment_status === 'paid' ? $t('Settled') : r.payment_status === 'partial' ? $t('Partial') : $t('Unpaid') }}
                    </span>
                </template>

                <template #cell-actions="{ row: r }">
                    <div class="flex items-center justify-end gap-2">
                        <Link :href="`/portal/purchase-returns/${r.id}`" class="text-xs font-bold text-emerald-700 hover:underline">
                            {{ $t('View') }}
                        </Link>
                        <Link
                            v-if="canManageBilling && r.status === 'draft'"
                            :href="`/portal/purchase-returns/${r.id}/edit`"
                            class="text-xs font-bold text-stone-600 hover:underline"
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
    returns: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({ total_returns: '0.00', credit_applied: '0.00', pending_refunds: '0.00' }) },
    suppliers: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    filters: { type: Object, default: () => ({}) },
    canManageBilling: { type: Boolean, default: false },
});

const filterForm = reactive({
    search: props.filters.search || '',
    supplier_id: props.filters.supplier_id || '',
    return_mode: props.filters.return_mode || '',
    status: props.filters.status || '',
    payment_status: props.filters.payment_status || '',
});

const columns = computed(() => [
    { key: 'return_number', label: trans('Return #'), sortable: true },
    { key: 'supplier_name', label: trans('Supplier'), sortable: false },
    { key: 'return_mode', label: trans('Mode'), sortable: false },
    { key: 'return_date', label: trans('Date'), sortable: true },
    { key: 'total_amount', label: trans('Total'), sortable: true },
    { key: 'refundable_amount', label: trans('Refundable'), sortable: true },
    { key: 'status', label: trans('Status'), sortable: true },
    { key: 'payment_status', label: trans('Refund Status'), sortable: true },
    { key: 'actions', label: '', sortable: false, align: 'end' },
]);

const applyFilters = () => {
    router.get('/portal/purchase-returns', { ...filterForm }, { preserveState: true, replace: true });
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.supplier_id = '';
    filterForm.return_mode = '';
    filterForm.status = '';
    filterForm.payment_status = '';
    applyFilters();
};

const handleSort = ({ key, dir }) => {
    router.get(
        '/portal/purchase-returns',
        { ...filterForm, sort_by: key, sort_dir: dir },
        { preserveState: true, replace: true }
    );
};
</script>
