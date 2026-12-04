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
                        href="/portal/inventory/receive"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                    >
                        {{ $t('Stock Intake') }}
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
                    <label class="block text-[11px] font-bold text-stone-500 uppercase mb-1">{{ $t('From Date') }}</label>
                    <input v-model="dateFrom" type="date" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500" />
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
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-start border-collapse">
                        <thead>
                            <tr class="border-b border-stone-200 bg-stone-50 text-[11px] font-bold text-stone-500 uppercase tracking-wider">
                                <th class="py-3 px-4">{{ $t('Date & Time') }}</th>
                                <th class="py-3 px-4">{{ $t('Movement') }}</th>
                                <th class="py-3 px-4">{{ $t('Product & SKU') }}</th>
                                <th class="py-3 px-4">{{ $t('Batch / Lot') }}</th>
                                <th class="py-3 px-4 text-end">{{ $t('Quantity') }}</th>
                                <th class="py-3 px-4 text-end">{{ $t('Balance After') }}</th>
                                <th class="py-3 px-4">{{ $t('Recorded By') }}</th>
                                <th class="py-3 px-4">{{ $t('Reason / Notes') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 text-xs">
                            <tr v-for="item in movements.data" :key="item.id" class="hover:bg-stone-50/70 transition">
                                <td class="py-3 px-4 font-mono text-stone-600 whitespace-nowrap">
                                    {{ item.created_at_formatted || '—' }}
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border" :class="typeBadgeClass(item.movement_type)">
                                        {{ typeLabel(item.movement_type) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-stone-900">{{ item.product?.name || '—' }}</div>
                                    <div class="text-[11px] text-stone-400 font-mono">{{ item.product?.sku || '' }}</div>
                                </td>
                                <td class="py-3 px-4 font-mono text-stone-700">
                                    <div>{{ item.batch?.batch_number || '—' }}</div>
                                    <div v-if="item.container_identifier" class="text-[10px] text-stone-400">{{ item.container_identifier }}</div>
                                </td>
                                <td class="py-3 px-4 text-end font-mono font-bold whitespace-nowrap" :class="item.is_deduction ? 'text-rose-600' : 'text-emerald-700'">
                                    {{ formatQuantity(item) }} {{ item.product?.base_unit }}
                                </td>
                                <td class="py-3 px-4 text-end font-mono text-stone-800 whitespace-nowrap">
                                    {{ parseFloat(item.balance_after || '0') }} {{ item.product?.base_unit }}
                                </td>
                                <td class="py-3 px-4 text-stone-700">
                                    <div>{{ item.recorded_by || 'System' }}</div>
                                    <div v-if="item.witnessed_by" class="text-[10px] text-stone-400">
                                        {{ $t('Witness:') }} {{ item.witnessed_by }}
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-stone-600 max-w-xs truncate" :title="item.reason">
                                    {{ item.reason || '—' }}
                                </td>
                            </tr>
                            <tr v-if="!movements.data || movements.data.length === 0">
                                <td colspan="8" class="py-12 text-center text-stone-400">
                                    {{ $t('No inventory movements recorded yet.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="movements.last_page > 1" class="px-4 py-3 border-t border-stone-100 bg-stone-50 flex items-center justify-between text-xs text-stone-600">
                    <span>{{ $t('Total movements:') }} <strong>{{ movements.total }}</strong></span>
                    <div class="flex items-center gap-1 flex-wrap">
                        <template v-for="(link, idx) in movements.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                class="px-2.5 py-1 rounded-lg border text-xs font-semibold transition"
                                :class="link.active ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-stone-700 border-stone-200 hover:bg-stone-100'"
                                v-html="link.label"
                            />
                            <span v-else class="px-2.5 py-1 text-stone-400" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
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
    filters: {
        type: Object,
        default: () => ({
            product_id: '',
            movement_type: '',
            search: '',
            date_from: '',
            date_to: '',
        }),
    },
});

const productId = ref(props.filters.product_id || '');
const movementType = ref(props.filters.movement_type || '');
const search = ref(props.filters.search || '');
const dateFrom = ref(props.filters.date_from || '');
const dateTo = ref(props.filters.date_to || '');

const applyFilters = () => {
    router.get(
        '/portal/inventory/movements',
        {
            product_id: productId.value || undefined,
            movement_type: movementType.value || undefined,
            search: search.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
        },
        { preserveState: true, replace: true }
    );
};

const clearFilters = () => {
    productId.value = '';
    movementType.value = '';
    search.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/portal/inventory/movements', {}, { preserveState: true, replace: true });
};

const typeLabel = (type) => {
    const map = {
        receive: trans('Stock Intake'),
        dispense: trans('Dispense'),
        dose_administration: trans('Dose Administered'),
        wastage_discard: trans('Waste / Discard'),
        audit_adjustment: trans('Audit Adjustment'),
        transfer: trans('Transfer'),
    };
    return map[type] || type;
};

const typeBadgeClass = (type) => {
    if (type === 'receive') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }
    if (type === 'wastage_discard') {
        return 'bg-rose-50 text-rose-700 border-rose-200';
    }
    if (type === 'dose_administration' || type === 'dispense') {
        return 'bg-sky-50 text-sky-700 border-sky-200';
    }
    return 'bg-amber-50 text-amber-800 border-amber-200';
};

const formatQuantity = (item) => {
    const qty = parseFloat(item.quantity || '0');
    if (item.movement_type === 'audit_adjustment' && qty === 0) {
        return '0';
    }
    const sign = item.is_deduction ? '-' : '+';
    return `${sign}${qty}`;
};
</script>
