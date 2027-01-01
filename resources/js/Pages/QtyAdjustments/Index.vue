<template>
    <ClinicLayout :title="$t('Stock Adjustments')">
        <div class="space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Stock Adjustments') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Record opening stock, manual quantity corrections, and inventory audit adjustments.') }}
                    </p>
                </div>

                <Link
                    v-if="canAdjustStock"
                    href="/portal/qty-adjustments/create"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('New Stock Adjustment') }}
                </Link>
            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Search') }}</label>
                    <input
                        v-model="filterForm.search"
                        type="search"
                        :placeholder="$t('Product, batch #, or reason...')"
                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                        @keydown.enter.prevent="applyFilters"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Product') }}</label>
                    <select v-model="filterForm.product_id" @change="applyFilters" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All Products') }}</option>
                        <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Adjustment Type') }}</label>
                    <select v-model="filterForm.adjustment_type" @change="applyFilters" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                        <option value="">{{ $t('All Types') }}</option>
                        <option value="opening_stock">{{ $t('Opening Stock') }}</option>
                        <option value="increase">{{ $t('Increase') }}</option>
                        <option value="decrease">{{ $t('Decrease') }}</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="applyFilters" class="flex-1 px-3 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                        {{ $t('Filter') }}
                    </button>
                    <button type="button" @click="resetFilters" class="px-3 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200">
                        {{ $t('Reset') }}
                    </button>
                </div>
            </div>

            <!-- DataTable -->
            <DataTable
                :columns="columns"
                :rows="adjustments"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'created_at'"
                :sort-dir="filters.sort_dir || 'desc'"
                :empty-text="$t('No stock adjustments recorded yet.')"
                compact
                @sort="handleSort"
            >
                <template #cell-created_at="{ row: a }">
                    <span class="font-mono text-stone-600 whitespace-nowrap">{{ a.created_at_formatted }}</span>
                </template>
                <template #cell-adjustment_type="{ row: a }">
                    <span
                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                        :class="a.adjustment_type === 'decrease' ? 'bg-rose-50 text-rose-700' : a.adjustment_type === 'opening_stock' ? 'bg-sky-50 text-sky-700' : 'bg-emerald-50 text-emerald-700'"
                    >
                        {{ typeLabel(a.adjustment_type) }}
                    </span>
                </template>
                <template #cell-product_name="{ row: a }">
                    <span class="font-bold text-stone-900 block">{{ a.product_name }}</span>
                    <span class="text-[11px] font-mono text-stone-400">{{ a.product_sku }}</span>
                </template>
                <template #cell-batch_number="{ row: a }">
                    <span class="font-mono text-stone-800 block">{{ a.batch_number }}</span>
                    <span v-if="a.expiration_date" class="text-[11px] font-mono text-stone-400">{{ a.expiration_date }}</span>
                </template>
                <template #cell-containers_count="{ row: a }">
                    <span
                        class="font-mono font-bold"
                        dir="ltr"
                        :class="a.adjustment_type === 'decrease' ? 'text-rose-600' : 'text-emerald-700'"
                    >
                        {{ a.adjustment_type === 'decrease' ? '-' : '+' }}{{ a.containers_count }}
                    </span>
                    <span class="text-[11px] text-stone-400 ms-1">
                        ({{ parseFloat(a.total_base_quantity) }} {{ a.base_unit }})
                    </span>
                </template>
                <template #cell-reason="{ row: a }">
                    <span class="text-stone-600 max-w-xs truncate block" :title="a.reason">{{ a.reason }}</span>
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
    adjustments: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    products: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    filters: { type: Object, default: () => ({}) },
    canAdjustStock: { type: Boolean, default: false },
});

const filterForm = reactive({
    search: props.filters.search || '',
    product_id: props.filters.product_id || '',
    adjustment_type: props.filters.adjustment_type || '',
});

const columns = computed(() => [
    { key: 'created_at', label: trans('Date & Time'), sortable: true },
    { key: 'adjustment_type', label: trans('Adjustment Type'), sortable: true },
    { key: 'product_name', label: trans('Medication') },
    { key: 'batch_number', label: trans('Batch #'), sortable: true },
    { key: 'containers_count', label: trans('Quantity'), sortable: true },
    { key: 'recorded_by_name', label: trans('Recorded By') },
    { key: 'reason', label: trans('Reason') },
]);

const typeLabel = (t) => {
    if (t === 'opening_stock') return trans('Opening Stock');
    if (t === 'increase') return trans('Increase');
    return trans('Decrease');
};

const applyFilters = () => {
    router.get('/portal/qty-adjustments', { ...filterForm }, { preserveState: true, replace: true });
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.product_id = '';
    filterForm.adjustment_type = '';
    applyFilters();
};

const handleSort = ({ key, dir }) => {
    router.get('/portal/qty-adjustments', { ...filterForm, sort_by: key, sort_dir: dir }, { preserveState: true, replace: true });
};
</script>
