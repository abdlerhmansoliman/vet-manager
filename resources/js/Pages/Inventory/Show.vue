<template>
    <ClinicLayout :title="product.name">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                            {{ product.name }}
                        </h1>
                        <span v-if="product.is_controlled" class="px-2 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-900 border border-amber-200">
                            DEA S-{{ product.controlled_schedule }}
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1 tabular-nums" dir="ltr">
                        SKU: <strong class="text-stone-700">{{ product.sku }}</strong>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/portal/inventory"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50 transition"
                    >
                        <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Inventory') }}
                    </Link>
                    <Link
                        :href="`/portal/inventory/${product.id}/edit`"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200 transition"
                    >
                        {{ $t('Edit Product') }}
                    </Link>
                    <Link
                        :href="`/portal/purchases/create?product_id=${product.id}`"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                    >
                        {{ $t('+ New Purchase Invoice') }}
                    </Link>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Current Balance') }}</span>
                    <p
                        class="mt-1.5 text-xl font-extrabold tabular-nums"
                        dir="ltr"
                        :class="isLowStock ? 'text-rose-600' : 'text-emerald-700'"
                    >
                        {{ product.current_stock || '0.0000' }} {{ product.base_unit }}
                    </p>
                    <span v-if="isLowStock" class="inline-block mt-1 text-[11px] font-bold text-rose-600">
                        {{ $t('Low Stock Alert') }}
                    </span>
                </div>

                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Reorder Point') }}</span>
                    <p class="mt-1.5 text-xl font-extrabold text-stone-900 tabular-nums" dir="ltr">
                        {{ product.reorder_threshold || '0.0000' }} {{ product.base_unit }}
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Default Purchase Price') }} / {{ $t('Selling Price') }}</span>
                    <p class="mt-1.5 text-sm font-extrabold text-stone-900 tabular-nums" dir="ltr">
                        {{ product.default_purchase_price ? `${product.default_purchase_price} ${currency}` : '—' }}
                        <span class="text-stone-400 mx-1">/</span>
                        <span class="text-emerald-700">{{ product.selling_price ? `${product.selling_price} ${currency}` : '—' }}</span>
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-500">{{ $t('Default Tax') }}</span>
                    <p class="mt-1.5 text-sm font-extrabold text-stone-900">
                        <template v-if="product.tax_name">
                            {{ product.tax_name }}
                            <span class="text-emerald-700 tabular-nums" dir="ltr">
                                ({{ product.tax_type === 'fixed' ? `${product.tax_rate} ${currency}` : `${product.tax_rate}%` }})
                            </span>
                        </template>
                        <template v-else>{{ $t('No Tax (0%)') }}</template>
                    </p>
                </div>
            </div>

            <!-- Specifications -->
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2.5 mb-4">
                    {{ $t('Product Specifications') }}
                </h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <span class="text-stone-500 block">{{ $t('Base Unit') }}</span>
                        <strong class="text-stone-900 uppercase mt-0.5 block">{{ product.base_unit }}</strong>
                    </div>
                    <div>
                        <span class="text-stone-500 block">{{ $t('Content / Container') }}</span>
                        <strong class="text-stone-900 tabular-nums mt-0.5 block" dir="ltr">
                            {{ product.packaging_factor }} {{ product.base_unit }}
                        </strong>
                    </div>
                    <div>
                        <span class="text-stone-500 block">{{ $t('Package Description') }}</span>
                        <strong class="text-stone-900 mt-0.5 block">{{ product.package_description || '—' }}</strong>
                    </div>
                </div>
            </div>

            <!-- Active Batches -->
            <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-2xs">
                <div class="px-5 py-4 border-b border-stone-100 flex items-center justify-between">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Active Batches') }} ({{ product.batches?.length || 0 }})
                    </h2>
                </div>
                <div v-if="!product.batches || product.batches.length === 0" class="p-6 text-center text-xs text-stone-400">
                    {{ $t('No active batches recorded for this product yet.') }}
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-100 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Lot / Batch Number') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Expiration Date') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Initial Qty') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Current Balance') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Sealed / Opened') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="b in product.batches" :key="b.id">
                                <td class="px-4 py-3 font-bold text-stone-900 tabular-nums" dir="ltr">{{ b.batch_number }}</td>
                                <td class="px-4 py-3 text-stone-600 tabular-nums" dir="ltr">{{ b.expiration_date || '—' }}</td>
                                <td class="px-4 py-3 text-end text-stone-600 tabular-nums" dir="ltr">{{ b.initial_base_quantity }} {{ product.base_unit }}</td>
                                <td class="px-4 py-3 text-end font-bold text-emerald-700 tabular-nums" dir="ltr">{{ b.current_base_balance }} {{ product.base_unit }}</td>
                                <td class="px-4 py-3 text-end text-stone-600 tabular-nums" dir="ltr">{{ b.sealed_containers }} / {{ b.opened_containers }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Last Movements (up to 10) -->
            <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-2xs">
                <div class="px-5 py-4 border-b border-stone-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                            {{ $t('Recent Stock Movements') }}
                        </h2>
                        <p class="text-[11px] text-stone-500 mt-0.5">
                            {{ $t('Latest intakes, doses, waste logs, and batch adjustments.') }}
                        </p>
                    </div>
                    <Link
                        :href="`/portal/inventory/movements?product_id=${product.id}`"
                        class="text-xs font-bold text-emerald-700 hover:underline"
                    >
                        {{ $t('View Full History') }} &rarr;
                    </Link>
                </div>

                <div v-if="!movements || movements.length === 0" class="p-6 text-center text-xs text-stone-400">
                    {{ $t('No inventory movements recorded yet.') }}
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-100 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Date & Time') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Stock Movement') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Batch / Lot') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Quantity') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Balance After') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Recorded By') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Reason / Notes') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="m in movements" :key="m.id">
                                <td class="px-4 py-3 text-stone-500 tabular-nums whitespace-nowrap" dir="ltr">{{ m.created_at_formatted || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border whitespace-nowrap"
                                        :class="typeBadgeClass(m.movement_type)"
                                    >
                                        {{ typeLabel(m.movement_type) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-stone-700 tabular-nums" dir="ltr">{{ m.batch?.batch_number || '—' }}</td>
                                <td class="px-4 py-3 text-end font-bold tabular-nums whitespace-nowrap" dir="ltr" :class="m.is_deduction ? 'text-rose-600' : 'text-emerald-700'">
                                    {{ m.is_deduction ? '-' : '+' }}{{ Math.abs(parseFloat(m.quantity || '0')) }} {{ product.base_unit }}
                                </td>
                                <td class="px-4 py-3 text-end text-stone-800 tabular-nums whitespace-nowrap" dir="ltr">
                                    {{ parseFloat(m.balance_after || '0') }} {{ product.base_unit }}
                                </td>
                                <td class="px-4 py-3 text-stone-700">{{ m.recorded_by || 'System' }}</td>
                                <td class="px-4 py-3 text-stone-600 max-w-xs truncate" :title="m.reason">{{ m.reason || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';

const props = defineProps({
    product: { type: Object, required: true },
    movements: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});

const isLowStock = computed(
    () => parseFloat(props.product.current_stock || 0) <= parseFloat(props.product.reorder_threshold || 0)
);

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
    if (type === 'receive') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (type === 'wastage_discard' || type === 'purchase_return') return 'bg-rose-50 text-rose-700 border-rose-200';
    if (type === 'sales_return') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (type === 'dose_administration' || type === 'dispense') return 'bg-sky-50 text-sky-700 border-sky-200';
    return 'bg-amber-50 text-amber-800 border-amber-200';
};
</script>
