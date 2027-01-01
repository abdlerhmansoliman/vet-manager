<template>
    <ClinicLayout :title="$t('Pharmacy & Stock Catalog')">
        <div class="space-y-6 pb-12">
            <!-- HEADER -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center space-x-2 rtl:space-x-reverse mb-1">
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-bold text-[11px] uppercase tracking-wider">
                            {{ $t('eMAR & Inventory') }}
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Pharmacy & Stock Catalog') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Pharmaceutical ledger, batch tracking, FEFO dispensing, and waste deduction.') }}
                    </p>
                </div>

                <div class="flex items-center space-x-2 rtl:space-x-reverse self-start sm:self-auto flex-wrap gap-y-2">
                    <Link
                        href="/portal/inventory/create"
                        class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                    >
                        {{ $t('+ New Drug / Item') }}
                    </Link>

                    <Link
                        v-if="canManageBilling"
                        href="/portal/sales/pharmacy/create"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-teal-600 hover:bg-teal-700 shadow-sm transition active:scale-95"
                    >
                        <span>+ {{ $t('Pharmacy Sale') }}</span>
                    </Link>

                    <Link
                        href="/portal/purchases/create"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>{{ $t('+ New Purchase Invoice') }}</span>
                    </Link>

                    <Link
                        href="/portal/inventory/receive"
                        class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                    >
                        {{ $t('Opening Stock / Direct Receive') }}
                    </Link>

                    <Link
                        href="/portal/inventory/waste"
                        class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition active:scale-95"
                    >
                        {{ $t('Log Waste') }}
                    </Link>

                    <Link
                        href="/portal/inventory/movements"
                        class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 border border-stone-200 transition active:scale-95"
                    >
                        {{ $t('Movement History') }}
                    </Link>
                </div>
            </div>

            <!-- TELEMETRY KPI CARDS -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl p-5 border border-stone-200/80 shadow-2xs flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-stone-400 uppercase tracking-wider block">{{ $t('Total Formulary SKUs') }}</span>
                        <span class="text-2xl font-extrabold text-stone-900 mt-1 block">{{ totalProductsCount }}</span>
                        <span class="text-[11px] text-stone-500 mt-0.5 block">{{ $t('Active medications & supplies') }}</span>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-stone-50 text-stone-700 flex items-center justify-center border border-stone-200">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                    </div>
                </div>

                <div class="bg-white rounded-2xl p-5 border border-stone-200/80 shadow-2xs flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-stone-400 uppercase tracking-wider block">{{ $t('Low Stock Deficits') }}</span>
                        <span class="text-2xl font-extrabold text-rose-600 mt-1 block">{{ lowStockCount }}</span>
                        <span class="text-[11px] text-rose-700 font-semibold mt-0.5 block">{{ $t('Below reorder threshold') }}</span>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center border border-rose-100">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                </div>

                <div class="bg-white rounded-2xl p-5 border border-stone-200/80 shadow-2xs flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-stone-400 uppercase tracking-wider block">{{ $t('Controlled Substances') }}</span>
                        <span class="text-2xl font-extrabold text-amber-700 mt-1 block">{{ controlledCount }}</span>
                        <span class="text-[11px] text-amber-800 font-semibold mt-0.5 block">{{ $t('DEA Schedule II-V registered') }}</span>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center border border-amber-100">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- SEARCH & FILTER MATRIX -->
            <div class="bg-white rounded-2xl p-4 border border-stone-200/80 shadow-2xs space-y-3">
                <div class="flex items-center space-x-1.5 rtl:space-x-reverse overflow-x-auto pb-1">
                    <button
                        type="button"
                        @click="selectedFilter = 'all'"
                        :class="[
                            'px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap',
                            selectedFilter === 'all'
                                ? 'bg-emerald-600 text-white shadow-2xs'
                                : 'bg-stone-50 text-stone-600 hover:bg-stone-100'
                        ]"
                    >
                        {{ $t('All Formulary') }} ({{ totalProductsCount }})
                    </button>
                    <button
                        type="button"
                        @click="selectedFilter = 'controlled'"
                        :class="[
                            'px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap',
                            selectedFilter === 'controlled'
                                ? 'bg-emerald-600 text-white shadow-2xs'
                                : 'bg-stone-50 text-stone-600 hover:bg-stone-100'
                        ]"
                    >
                        {{ $t('Controlled (DEA)') }} ({{ controlledCount }})
                    </button>
                    <button
                        type="button"
                        @click="selectedFilter = 'low_stock'"
                        :class="[
                            'px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap',
                            selectedFilter === 'low_stock'
                                ? 'bg-rose-600 text-white shadow-2xs'
                                : 'bg-stone-50 text-stone-600 hover:bg-stone-100'
                        ]"
                    >
                        {{ $t('Low Stock Alert') }} ({{ lowStockCount }})
                    </button>
                </div>

                <div class="relative">
                    <input
                        v-model="search"
                        @input="handleSearch"
                        type="text"
                        :placeholder="$t('Search inventory by product name, SKU, or active ingredients...')"
                        class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>
            </div>

            <!-- INVENTORY TABLE -->
            <DataTable
                :columns="productColumns"
                :rows="filteredProducts"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'created_at'"
                :sort-dir="filters.sort_dir || 'desc'"
                @sort="handleSort"
            >
                <template #cell-name="{ row: p }">
                    <div class="flex items-center space-x-2.5 rtl:space-x-reverse font-bold text-stone-900">
                        <div class="w-8 h-8 rounded-lg bg-stone-100 text-stone-700 font-bold flex items-center justify-center text-xs shrink-0 border border-stone-200">
                            <svg class="w-4 h-4 text-stone-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center space-x-1.5 rtl:space-x-reverse">
                                <Link
                                    :href="`/portal/inventory/${p.id}`"
                                    class="block text-sm font-bold text-stone-900 hover:text-emerald-700 hover:underline"
                                >
                                    {{ p.name }}
                                </Link>
                                <span v-if="p.is_controlled" class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
                                    DEA S-{{ p.controlled_schedule }}
                                </span>
                            </div>
                            <span class="font-mono text-[11px] text-stone-400 font-normal block">{{ p.sku }}</span>
                        </div>
                    </div>
                </template>

                <template #cell-base_unit="{ row: p }">
                    <span class="text-stone-600 font-semibold capitalize">{{ p.base_unit }}</span>
                </template>

                <template #cell-current_stock="{ row: p }">
                    <div class="font-mono font-bold flex items-center space-x-1.5 rtl:space-x-reverse" :class="[parseFloat(p.current_stock || 0) <= parseFloat(p.reorder_threshold || 0) ? 'text-rose-600' : 'text-stone-900']">
                        <span>{{ p.current_stock || '0.0000' }} {{ p.base_unit }}</span>
                        <span v-if="parseFloat(p.current_stock || 0) <= parseFloat(p.reorder_threshold || 0)" class="w-2 h-2 rounded-full bg-rose-600 animate-pulse"></span>
                    </div>
                </template>

                <template #cell-reorder_threshold="{ row: p }">
                    <span class="text-stone-500 font-mono text-xs">{{ p.reorder_threshold || '—' }} {{ p.base_unit }}</span>
                </template>

                <template #cell-batches="{ row: p }">
                    <button
                        type="button"
                        @click="toggleProductBatches(p.id)"
                        class="px-2 py-0.5 rounded-md bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-bold inline-flex items-center gap-1 transition"
                    >
                        <span>{{ p.batches_count || (p.batches ? p.batches.length : 0) }} {{ $t('batch(es)') }}</span>
                        <svg v-if="(p.batches || []).length > 0" class="w-3 h-3 transition-transform" :class="{ 'rotate-180': expandedProductIds[p.id] }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </template>

                <template #cell-actions="{ row: p }">
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
                        <Link
                            :href="`/portal/inventory/${p.id}`"
                            class="text-xs font-bold text-stone-700 hover:text-emerald-700 hover:underline"
                        >
                            {{ $t('View') }}
                        </Link>
                        <Link
                            :href="`/portal/inventory/${p.id}/edit`"
                            class="text-xs font-bold text-emerald-700 hover:underline"
                        >
                            {{ $t('Edit') }}
                        </Link>
                        <Link
                            :href="`/portal/purchases/create?product_id=${p.id}`"
                            class="px-2.5 py-1 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition inline-block"
                        >
                            {{ $t('+ Intake') }}
                        </Link>
                    </div>
                </template>

                <template #expanded="{ row: p, colspan }">
                    <tr v-if="expandedProductIds[p.id] && (p.batches || []).length > 0" class="bg-stone-50/80">
                        <td :colspan="colspan" class="px-6 py-3">
                            <div class="rounded-xl border border-stone-200 bg-white overflow-hidden">
                                <table class="w-full text-start text-xs">
                                    <thead class="bg-stone-50 text-stone-500 text-[11px] font-bold uppercase border-b border-stone-200">
                                        <tr>
                                            <th class="px-3.5 py-2 text-start">{{ $t('Lot / Batch Number') }}</th>
                                            <th class="px-3.5 py-2 text-start">{{ $t('Expiration Date') }}</th>
                                            <th class="px-3.5 py-2 text-start">{{ $t('Current Balance') }}</th>
                                            <th v-if="canEditBatches" class="px-3.5 py-2 text-end">{{ $t('Actions') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-stone-100">
                                        <tr v-for="b in p.batches" :key="b.id">
                                            <td class="px-3.5 py-2 font-mono font-bold text-stone-800">{{ b.batch_number }}</td>
                                            <td class="px-3.5 py-2 font-mono text-stone-600">{{ b.expiration_date }}</td>
                                            <td class="px-3.5 py-2 font-mono text-emerald-700 font-semibold">{{ b.current_base_balance }} {{ p.base_unit }}</td>
                                            <td v-if="canEditBatches" class="px-3.5 py-2 text-end">
                                                <button
                                                    type="button"
                                                    @click="openBatchEdit(p, b)"
                                                    class="text-xs font-bold text-stone-700 hover:text-emerald-700 hover:underline"
                                                >
                                                    {{ $t('Edit') }}
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </td>
                    </tr>
                </template>

                <template #empty>
                    <div class="py-6 text-center text-stone-500">
                        <p class="font-semibold">{{ $t('No products cataloged in the pharmacy yet.') }}</p>
                        <Link
                            href="/portal/inventory/create"
                            class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                        >
                            {{ $t('+ New Drug / Item') }}
                        </Link>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- Edit Batch Metadata Modal -->
        <div v-if="editingBatch" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-stone-200 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-stone-100">
                    <div>
                        <h3 class="text-sm font-extrabold text-stone-900">{{ $t('Edit Batch Metadata') }}</h3>
                        <p class="text-xs text-stone-500">{{ editingProductName }}</p>
                    </div>
                    <button type="button" @click="closeBatchEdit" class="text-stone-400 hover:text-stone-700 text-lg font-bold">&times;</button>
                </div>

                <form @submit.prevent="submitBatchEdit" class="space-y-4">
                    <div>
                        <label for="edit_batch_number" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Lot / Batch Number') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="edit_batch_number"
                            v-model="batchForm.batch_number"
                            type="text"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="batchForm.errors.batch_number" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ batchForm.errors.batch_number }}
                        </p>
                    </div>

                    <div>
                        <label for="edit_expiration_date" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Expiration Date') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="edit_expiration_date"
                            v-model="batchForm.expiration_date"
                            type="date"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="batchForm.errors.expiration_date" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ batchForm.errors.expiration_date }}
                        </p>
                    </div>

                    <div>
                        <label for="edit_batch_reason" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Correction Reason (Optional)') }}
                        </label>
                        <input
                            id="edit_batch_reason"
                            v-model="batchForm.reason"
                            type="text"
                            :placeholder="$t('e.g., Fixed typo from supplier invoice')"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div class="pt-3 border-t border-stone-100 flex items-center justify-end gap-2">
                        <button type="button" @click="closeBatchEdit" class="px-4 py-2 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="batchForm.processing"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition disabled:opacity-50"
                        >
                            {{ batchForm.processing ? $t('Saving...') : $t('Save Changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- RECENT INVENTORY MOVEMENTS -->
        <div class="mt-6 space-y-3">
            <div class="flex items-center justify-between px-1">
                <div>
                    <h2 class="text-sm font-extrabold text-stone-900">{{ $t('Recent Stock Movements') }}</h2>
                    <p class="text-[11px] text-stone-500">{{ $t('Latest intakes, doses, waste logs, and batch adjustments.') }}</p>
                </div>
                <Link href="/portal/inventory/movements" class="text-xs font-bold text-emerald-700 hover:underline">
                    {{ $t('View Full History') }} &rarr;
                </Link>
            </div>
            <DataTable
                :columns="recentMovementColumns"
                :rows="recentMovements"
                :compact="true"
                :empty-text="$t('No inventory movements recorded yet.')"
            >
                <template #cell-created_at_formatted="{ row: m }">
                    <span class="font-mono text-stone-500 whitespace-nowrap">{{ m.created_at_formatted || '—' }}</span>
                </template>
                <template #cell-movement_type="{ row: m }">
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border whitespace-nowrap"
                        :class="typeBadgeClass(m.movement_type)"
                    >
                        {{ typeLabel(m.movement_type) }}
                    </span>
                </template>
                <template #cell-product="{ row: m }">
                    <span class="font-bold text-stone-900">{{ m.product?.name || '—' }}</span>
                </template>
                <template #cell-batch="{ row: m }">
                    <span class="font-mono text-stone-600">{{ m.batch?.batch_number || '—' }}</span>
                </template>
                <template #cell-quantity="{ row: m }">
                    <span class="font-mono font-bold whitespace-nowrap" dir="ltr" :class="m.is_deduction ? 'text-rose-600' : 'text-emerald-700'">
                        {{ m.is_deduction ? '-' : '+' }}{{ Math.abs(parseFloat(m.quantity || '0')) }} {{ m.product?.base_unit }}
                    </span>
                </template>
                <template #cell-recorded_by="{ row: m }">
                    <span class="text-stone-600">{{ m.recorded_by || 'System' }}</span>
                </template>
            </DataTable>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    products: {
        type: Array,
        default: () => [],
    },
    pagination: {
        type: Object,
        default: () => null,
    },
    stats: {
        type: Object,
        default: () => null,
    },
    canEditBatches: {
        type: Boolean,
        default: false,
    },
    canManageBilling: {
        type: Boolean,
        default: false,
    },
    recentMovements: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', sort_by: 'created_at', sort_dir: 'desc' }),
    },
});

const productColumns = computed(() => [
    { key: 'name', label: trans('Product & SKU'), sortable: true },
    { key: 'base_unit', label: trans('Base Unit'), sortable: true },
    { key: 'current_stock', label: trans('Current Balance') },
    { key: 'reorder_threshold', label: trans('Reorder Point'), sortable: true },
    { key: 'batches', label: trans('Active Batches') },
    { key: 'actions', label: trans('Actions'), align: 'end' },
]);

const recentMovementColumns = computed(() => [
    { key: 'created_at_formatted', label: trans('Date & Time') },
    { key: 'movement_type', label: trans('Stock Movement') },
    { key: 'product', label: trans('Product & SKU') },
    { key: 'batch', label: trans('Batch / Lot') },
    { key: 'quantity', label: trans('Quantity'), align: 'end' },
    { key: 'recorded_by', label: trans('Recorded By') },
]);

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

const search = ref(props.filters.search || '');
const selectedFilter = ref('all');
const expandedProductIds = ref({});

const toggleProductBatches = (productId) => {
    expandedProductIds.value[productId] = !expandedProductIds.value[productId];
};

const editingBatch = ref(null);
const editingProductName = ref('');
const batchForm = useForm({
    batch_number: '',
    expiration_date: '',
    reason: '',
});

const openBatchEdit = (product, batch) => {
    editingBatch.value = batch;
    editingProductName.value = product.name;
    batchForm.batch_number = batch.batch_number || '';
    batchForm.expiration_date = batch.expiration_date || '';
    batchForm.reason = '';
    batchForm.clearErrors();
};

const closeBatchEdit = () => {
    if (batchForm.processing) return;
    editingBatch.value = null;
    batchForm.reset();
    batchForm.clearErrors();
};

const submitBatchEdit = () => {
    if (!editingBatch.value) return;
    batchForm.put(`/portal/inventory/batches/${editingBatch.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            closeBatchEdit();
        },
    });
};

const handleSearch = (extra = {}) => {
    router.get(
        '/portal/inventory',
        {
            search: search.value,
            sort_by: extra.sort_by ?? props.filters.sort_by,
            sort_dir: extra.sort_dir ?? props.filters.sort_dir,
        },
        { preserveState: true, replace: true }
    );
};

const handleSort = ({ key, dir }) => {
    handleSearch({ sort_by: key, sort_dir: dir });
};

const totalProductsCount = computed(() => props.stats?.total ?? props.products.length);
const controlledCount = computed(() => props.stats?.controlled ?? props.products.filter(p => p.is_controlled).length);
const lowStockCount = computed(() => props.stats?.low_stock ?? props.products.filter(p => parseFloat(p.current_stock || 0) <= parseFloat(p.reorder_threshold || 0)).length);

const filteredProducts = computed(() => {
    if (selectedFilter.value === 'controlled') {
        return props.products.filter(p => p.is_controlled);
    }
    if (selectedFilter.value === 'low_stock') {
        return props.products.filter(p => parseFloat(p.current_stock || 0) <= parseFloat(p.reorder_threshold || 0));
    }
    return props.products;
});
</script>
