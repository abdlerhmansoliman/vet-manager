<template>
    <Head :title="$t('Inventory Movement History')" />

    <ClinicLayout :title="$t('Inventory Movement History')">
        <div class="space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <Link href="/portal/inventory" class="text-xs font-bold text-emerald-700 hover:underline">
                        &larr; {{ $t('Back to Pharmacy Catalog') }}
                    </Link>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight mt-1">
                        {{ $t('Inventory Movement History') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Immutable audit ledger of all stock intakes, doses, waste logs, and batch adjustments.') }}
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <Link
                        href="/portal/qty-adjustments/create"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                    >
                        + {{ $t('Stock Adjustment') }}
                    </Link>
                    <Link
                        href="/portal/inventory/waste"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition"
                    >
                        {{ $t('Log Waste') }}
                    </Link>
                </div>
            </div>

            <!-- Filters -->
            <form @submit.prevent="applyFilters" class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-bold text-stone-500 uppercase mb-1">{{ $t('Search') }}</label>
                    <input
                        v-model="search"
                        type="text"
                        :placeholder="$t('Product, SKU, batch, or reason...')"
                        class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500"
                    />
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-stone-500 uppercase mb-1">{{ $t('Product') }}</label>
                    <select v-model="productId" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500">
                        <option value="">{{ $t('All Products') }}</option>
                        <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-stone-500 uppercase mb-1">{{ $t('Movement Type') }}</label>
                    <select v-model="movementType" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500">
                        <option value="">{{ $t('All Types') }}</option>
                        <option v-for="t in movementTypes" :key="t" :value="t">{{ typeLabel(t) }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-stone-500 uppercase mb-1">{{ $t('Source') }}</label>
                    <select v-model="sourceType" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500">
                        <option value="">{{ $t('All Sources') }}</option>
                        <option v-for="s in sourceTypes" :key="s" :value="s">{{ sourceLabel(s) }}</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                        {{ $t('Filter') }}
                    </button>
                    <button type="button" @click="clearFilters" class="px-3 py-2 rounded-xl border border-stone-200 text-stone-600 hover:bg-stone-50 text-xs font-semibold transition">
                        {{ $t('Reset') }}
                    </button>
                </div>
            </form>

            <!-- Ledger Table -->
            <DataTable
                :columns="movementColumns"
                :rows="movements.data || []"
                :pagination="movements"
                :sort-by="filters.sort_by || 'created_at'"
                :sort-dir="filters.sort_dir || 'desc'"
                :compact="true"
                :empty-text="$t('No inventory movements recorded yet.')"
                @sort="handleSort"
            >
                <template #cell-created_at="{ row: item }">
                    <span class="font-mono text-stone-600 whitespace-nowrap">{{ item.created_at_formatted || '—' }}</span>
                </template>
                <template #cell-movement_type="{ row: item }">
                    <div class="flex flex-col items-start gap-1">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border whitespace-nowrap" :class="typeBadgeClass(item.movement_type)">
                            {{ typeLabel(item.movement_type) }}
                        </span>
                        <span v-if="item.source_type" class="text-[10px] font-semibold text-stone-500">
                            {{ sourceLabel(item.source_type) }}
                        </span>
                    </div>
                </template>
                <template #cell-product="{ row: item }">
                    <div class="font-bold text-stone-900">{{ item.product?.name || '—' }}</div>
                    <div class="text-[11px] text-stone-400 font-mono">{{ item.product?.sku || '' }}</div>
                </template>
                <template #cell-batch="{ row: item }">
                    <div class="font-mono text-stone-700">{{ item.batch?.batch_number || '—' }}</div>
                    <div v-if="item.container_identifier" class="text-[10px] text-stone-400 font-mono">{{ item.container_identifier }}</div>
                </template>
                <template #cell-quantity="{ row: item }">
                    <span class="font-mono font-bold whitespace-nowrap" dir="ltr" :class="item.is_deduction ? 'text-rose-600' : 'text-emerald-700'">
                        {{ formatQuantity(item) }} {{ item.product?.base_unit }}
                    </span>
                </template>
                <template #cell-balance_after="{ row: item }">
                    <span class="font-mono text-stone-800 whitespace-nowrap">
                        {{ parseFloat(item.balance_after || '0') }} {{ item.product?.base_unit }}
                    </span>
                </template>
                <template #cell-recorded_by="{ row: item }">
                    <div class="text-stone-700">{{ item.recorded_by || 'System' }}</div>
                    <div v-if="item.witnessed_by" class="text-[10px] text-stone-400">
                        {{ $t('Witness:') }} {{ item.witnessed_by }}
                    </div>
                </template>
                <template #cell-reason="{ row: item }">
                    <span class="text-stone-600 max-w-xs truncate block" :title="item.reason">
                        {{ item.reason || '—' }}
                    </span>
                </template>
            </DataTable>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    movements: {
        type: Object,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
    movementTypes: {
        type: Array,
        default: () => [],
    },
    sourceTypes: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({
            product_id: '',
            movement_type: '',
            source_type: '',
            search: '',
            date_from: '',
            date_to: '',
        }),
    },
});

const movementColumns = computed(() => [
    { key: 'created_at', label: trans('Date & Time'), sortable: true },
    { key: 'movement_type', label: trans('Stock Movement'), sortable: true },
    { key: 'product', label: trans('Product & SKU') },
    { key: 'batch', label: trans('Batch / Lot') },
    { key: 'quantity', label: trans('Quantity'), align: 'end', sortable: true },
    { key: 'balance_after', label: trans('Balance After'), align: 'end', sortable: true },
    { key: 'recorded_by', label: trans('Recorded By') },
    { key: 'reason', label: trans('Reason / Notes') },
]);

const productId = ref(props.filters.product_id || '');
const movementType = ref(props.filters.movement_type || '');
const sourceType = ref(props.filters.source_type || '');
const search = ref(props.filters.search || '');
const dateFrom = ref(props.filters.date_from || '');
const dateTo = ref(props.filters.date_to || '');

const applyFilters = (extra = {}) => {
    router.get(
        '/portal/inventory/movements',
        {
            product_id: productId.value || undefined,
            movement_type: movementType.value || undefined,
            source_type: sourceType.value || undefined,
            search: search.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
            sort_by: extra.sort_by ?? props.filters.sort_by,
            sort_dir: extra.sort_dir ?? props.filters.sort_dir,
        },
        { preserveState: true, replace: true }
    );
};

const handleSort = ({ key, dir }) => {
    applyFilters({ sort_by: key, sort_dir: dir });
};

const clearFilters = () => {
    productId.value = '';
    movementType.value = '';
    sourceType.value = '';
    search.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/portal/inventory/movements', {}, { preserveState: true, replace: true });
};

const sourceLabel = (source) => {
    const map = {
        purchase_invoice: trans('Purchase Invoice'),
        qty_adjust: trans('Stock Adjustment'),
        purchase_return: trans('Purchase Return'),
        sales_invoice: trans('Sales Invoice'),
        dose_administration: trans('Dose Administered'),
        manual_waste: trans('Manual Waste'),
    };
    return map[source] || source;
};

const typeLabel = (type) => {
    const map = {
        receive: trans('Stock Intake'),
        dispense: trans('Dispense'),
        dose_administration: trans('Dose Administered'),
        wastage_discard: trans('Waste / Discard'),
        audit_adjustment: trans('Audit Adjustment'),
        transfer: trans('Transfer'),
        purchase_return: trans('Purchase Return'),
        sales_return: trans('Sales Return'),
    };
    return map[type] || type;
};

const typeBadgeClass = (type) => {
    if (type === 'receive') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }
    if (type === 'wastage_discard' || type === 'purchase_return') {
        return 'bg-rose-50 text-rose-700 border-rose-200';
    }
    if (type === 'sales_return') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }
    if (type === 'dose_administration' || type === 'dispense') {
        return 'bg-sky-50 text-sky-700 border-sky-200';
    }
    return 'bg-amber-50 text-amber-800 border-amber-200';
};

const formatQuantity = (item) => {
    const qty = Math.abs(parseFloat(item.quantity || '0'));
    if (item.movement_type === 'audit_adjustment' && qty === 0) {
        return '0';
    }
    const sign = item.is_deduction ? '-' : '+';
    return `${sign}${qty}`;
};
</script>
