<template>
    <ClinicLayout :title="$t('Receive Stock Batch')">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">{{ $t('Receive Stock Intake') }}</h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">{{ $t('Log new supplier shipment with lot/batch number and expiration date.') }}</p>
                </div>

                <Link href="/portal/inventory" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Pharmacy') }}
                </Link>
            </div>

            <!-- 1. Compact Entry Form -->
            <div class="bg-white p-5 sm:p-6 rounded-2xl border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-stone-100">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Add Medicine to Shipment') }}
                    </h2>
                    <button
                        type="button"
                        @click="toggleCalculator"
                        class="text-xs font-bold text-emerald-700 hover:text-emerald-800 hover:underline"
                    >
                        {{ showCalculator ? $t('Hide Calculator') : $t('Calculate from Cartons / Boxes') }}
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                    <div class="md:col-span-6">
                        <label for="draft_product_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Select Product') }} <span class="text-rose-500">*</span>
                        </label>
                        <ProductSelect
                            input-id="draft_product_id"
                            :model-value="draft.product_id"
                            @update:model-value="onDraftProductChange"
                            :products="products"
                            :placeholder="$t('Choose pharmaceutical product...')"
                        />
                    </div>

                    <div class="md:col-span-3">
                        <label for="draft_batch_number" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Lot / Batch Number') }} <span class="text-rose-500">*</span>
                        </label>
                        <div class="mt-1.5 flex items-center gap-1.5">
                            <input
                                id="draft_batch_number"
                                v-model="draft.batch_number"
                                type="text"
                                placeholder="LOT-2026-X88"
                                class="w-full min-w-0 rounded-xl border border-stone-300 px-3 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <button
                                type="button"
                                @click="generateBatchNumber"
                                class="shrink-0 px-2.5 py-2.5 rounded-xl border border-stone-300 bg-stone-50 hover:bg-stone-100 text-[11px] font-bold text-stone-700 transition"
                            >
                                {{ $t('Auto') }}
                            </button>
                        </div>
                    </div>

                    <div class="md:col-span-3">
                        <label for="draft_expiration_date" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Expiration Date') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="draft_expiration_date"
                            v-model="draft.expiration_date"
                            type="date"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>
                </div>

                <!-- Optional Packaging Calculator -->
                <div v-if="showCalculator" class="rounded-xl border border-stone-200 bg-stone-50/70 p-3.5 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="calc_cartons" class="block text-[11px] font-bold text-stone-600">{{ $t('Cartons') }}</label>
                        <input
                            id="calc_cartons"
                            v-model.number="cartonsCount"
                            @input="updateContainersFromCalc"
                            type="number"
                            min="1"
                            class="mt-1 w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-mono text-stone-900 focus:border-emerald-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label for="calc_boxes" class="block text-[11px] font-bold text-stone-600">{{ $t('Boxes per Carton') }}</label>
                        <input
                            id="calc_boxes"
                            v-model.number="boxesPerCarton"
                            @input="updateContainersFromCalc"
                            type="number"
                            min="1"
                            class="mt-1 w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-mono text-stone-900 focus:border-emerald-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label for="calc_units" class="block text-[11px] font-bold text-stone-600">{{ $t('Containers / Ampoules per Box') }}</label>
                        <input
                            id="calc_units"
                            v-model.number="unitsPerBox"
                            @input="updateContainersFromCalc"
                            type="number"
                            min="1"
                            class="mt-1 w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-mono text-stone-900 focus:border-emerald-500 focus:outline-none"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 items-end">
                    <div>
                        <label for="draft_containers_count" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Containers Count') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="draft_containers_count"
                            v-model.number="draft.containers_count"
                            type="number"
                            min="1"
                            max="1000"
                            step="1"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div>
                        <label for="draft_base_qty" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Content per Container') }}
                            <span v-if="getProduct(draft.product_id)?.base_unit" class="text-emerald-700">({{ getProduct(draft.product_id).base_unit }})</span>
                        </label>
                        <input
                            id="draft_base_qty"
                            v-model="draft.base_quantity_per_container"
                            type="number"
                            step="0.0001"
                            min="0.0001"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div>
                        <label for="draft_package_price" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Price per Container') }}
                        </label>
                        <input
                            id="draft_package_price"
                            v-model="draft.package_buy_price"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="25.00"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div>
                        <button
                            type="button"
                            @click="addToShipment"
                            class="w-full py-2.5 px-4 rounded-xl text-xs sm:text-sm font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 border border-emerald-300 transition active:scale-95"
                        >
                            {{ $t('+ Add to Shipment') }}
                        </button>
                    </div>
                </div>

                <!-- Live Draft Preview & Validation -->
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="text-emerald-800 font-medium">
                        {{ $t('Total Stock Entering:') }}
                        <strong class="font-mono">{{ getItemTotalBaseUnits(draft) }} {{ getProduct(draft.product_id)?.base_unit || '' }}</strong>
                        <span v-if="draftUnitCost" class="ms-3 font-mono text-stone-600">
                            {{ $t('Cost / Base Unit:') }} <strong>{{ draftUnitCost }}</strong>
                        </span>
                    </div>

                    <p v-if="draftError" class="text-rose-600 font-semibold">
                        {{ $t(draftError) }}
                    </p>
                </div>
            </div>

            <!-- Server Validation Errors -->
            <div v-if="serverErrors.length > 0" class="rounded-xl bg-rose-50 border border-rose-200 p-4 text-xs text-rose-700 space-y-1">
                <p v-for="(err, i) in serverErrors" :key="i" class="font-medium">{{ err }}</p>
            </div>

            <!-- 2. Shipment Items Table -->
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-stone-100 flex items-center justify-between">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Shipment Items') }} ({{ form.items.length }})
                    </h2>
                    <span v-if="totalShipmentCost" class="text-xs font-bold text-emerald-700 font-mono">
                        {{ $t('Total Shipment Cost:') }} {{ totalShipmentCost }}
                    </span>
                </div>

                <div v-if="form.items.length === 0" class="px-5 py-8 text-center text-xs text-stone-400">
                    {{ $t('No medicines added yet. Fill the form above and click "+ Add to Shipment".') }}
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-start border-collapse text-xs">
                        <thead>
                            <tr class="bg-stone-50 text-stone-500 uppercase text-[11px] font-bold border-b border-stone-200">
                                <th class="px-4 py-2.5 text-start">#</th>
                                <th class="px-4 py-2.5 text-start">{{ $t('Medication') }}</th>
                                <th class="px-4 py-2.5 text-start">{{ $t('Batch') }}</th>
                                <th class="px-4 py-2.5 text-start">{{ $t('Expiration') }}</th>
                                <th class="px-4 py-2.5 text-start">{{ $t('Quantity') }}</th>
                                <th class="px-4 py-2.5 text-start">{{ $t('Cost') }}</th>
                                <th class="px-4 py-2.5 text-end">{{ $t('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="(item, idx) in form.items" :key="idx" class="hover:bg-stone-50/60">
                                <td class="px-4 py-3 font-mono text-stone-500">{{ idx + 1 }}</td>
                                <td class="px-4 py-3 font-semibold text-stone-900">
                                    {{ getProduct(item.product_id)?.name }}
                                    <span class="text-[11px] font-mono text-stone-400 block">
                                        {{ getProduct(item.product_id)?.sku }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-800">{{ item.batch_number }}</td>
                                <td class="px-4 py-3 font-mono text-stone-600">{{ item.expiration_date }}</td>
                                <td class="px-4 py-3 font-mono">
                                    <span class="font-bold text-emerald-700">
                                        {{ getItemTotalBaseUnits(item) }} {{ getProduct(item.product_id)?.base_unit }}
                                    </span>
                                    <span class="text-[11px] text-stone-400 block">
                                        ({{ item.containers_count }} &times; {{ item.base_quantity_per_container }})
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-700">
                                    <template v-if="getItemLineTotal(item)">
                                        <strong>{{ getItemLineTotal(item) }}</strong>
                                        <span class="text-[11px] text-stone-400 block">({{ item.package_buy_price }} / pkg)</span>
                                    </template>
                                    <span v-else class="text-stone-300">—</span>
                                </td>
                                <td class="px-4 py-3 text-end space-x-2 rtl:space-x-reverse whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="editRow(idx)"
                                        class="text-xs font-bold text-stone-600 hover:text-stone-900 hover:underline"
                                    >
                                        {{ $t('Edit') }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeRow(idx)"
                                        class="text-xs font-bold text-rose-600 hover:text-rose-700 hover:underline"
                                    >
                                        {{ $t('Remove') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 3. Submit Footer -->
                <div class="px-5 py-4 bg-stone-50/70 border-t border-stone-200 flex items-center justify-end space-x-3 rtl:space-x-reverse">
                    <Link href="/portal/inventory" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                        {{ $t('Cancel') }}
                    </Link>
                    <button
                        type="button"
                        @click="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95 disabled:opacity-50"
                    >
                        {{ form.processing ? $t('Receiving...') : (form.items.length > 1 ? $t('Record Shipment Intake') : $t('Record Batch Intake')) }}
                    </button>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import ProductSelect from '@/Components/ProductSelect.vue';

const props = defineProps({
    products: {
        type: Array,
        default: () => [],
    },
    selectedProductId: {
        type: String,
        default: '',
    },
});

const getProduct = (productId) => props.products.find((p) => p.id === productId) || null;

const getInitialBaseQty = (productId) => {
    const product = getProduct(productId);
    const factor = Number(product?.packaging_factor || 0);
    return factor > 0 ? String(factor) : '1';
};

const createDraft = (productId = '') => ({
    product_id: productId,
    batch_number: '',
    expiration_date: '',
    containers_count: 1,
    base_quantity_per_container: getInitialBaseQty(productId),
    package_buy_price: '',
});

const draft = ref(createDraft(props.selectedProductId || ''));
const draftError = ref('');

const generateBatchNumber = () => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    const rand = Math.random().toString(36).substring(2, 6).toUpperCase();
    draft.value.batch_number = `LOT-${y}${m}${d}-${rand}`;
    draftError.value = '';
};

// Packaging calculator for the active entry form
const showCalculator = ref(false);
const cartonsCount = ref(1);
const boxesPerCarton = ref(1);
const unitsPerBox = ref(1);

const updateContainersFromCalc = () => {
    if (!showCalculator.value) return;
    const total = Math.max(
        1,
        (Number(cartonsCount.value) || 0) * (Number(boxesPerCarton.value) || 0) * (Number(unitsPerBox.value) || 0)
    );
    draft.value.containers_count = Math.floor(total);
};

const toggleCalculator = () => {
    showCalculator.value = !showCalculator.value;
    if (showCalculator.value) {
        updateContainersFromCalc();
    }
};

const onDraftProductChange = (productId) => {
    draft.value.product_id = productId;
    draft.value.base_quantity_per_container = getInitialBaseQty(productId);
    draftError.value = '';
};

const form = useForm({
    items: [],
});

const getItemTotalBaseUnits = (item) => {
    const count = Number(item.containers_count) || 0;
    const perContainer = Number(item.base_quantity_per_container) || 0;
    return (count * perContainer).toFixed(4).replace(/\.?0+$/, '') || '0';
};

const getItemLineTotal = (item) => {
    const price = Number(item.package_buy_price);
    const count = Number(item.containers_count) || 0;
    if (!price || price <= 0 || !count) return null;
    return (price * count).toFixed(2);
};

const draftUnitCost = computed(() => {
    const price = Number(draft.value.package_buy_price);
    const perContainer = Number(draft.value.base_quantity_per_container);
    if (!price || !perContainer || perContainer <= 0) return null;
    return (price / perContainer).toFixed(4);
});

const isDraftValid = () => {
    if (!draft.value.product_id) {
        draftError.value = 'Please select a medication first.';
        return false;
    }
    if (!draft.value.batch_number.trim()) {
        draftError.value = 'Please enter a lot / batch number.';
        return false;
    }
    if (!draft.value.expiration_date) {
        draftError.value = 'Please select an expiration date.';
        return false;
    }
    if ((Number(draft.value.containers_count) || 0) < 1) {
        draftError.value = 'Containers count must be at least 1.';
        return false;
    }
    if ((Number(draft.value.base_quantity_per_container) || 0) <= 0) {
        draftError.value = 'Content per container must be greater than 0.';
        return false;
    }
    draftError.value = '';
    return true;
};

const addToShipment = () => {
    if (!isDraftValid()) return;

    const normalizedBatch = draft.value.batch_number.trim().toUpperCase();
    const existingIndex = form.items.findIndex(
        (item) => item.product_id === draft.value.product_id && item.batch_number === normalizedBatch
    );

    if (existingIndex !== -1) {
        const existing = form.items[existingIndex];
        existing.containers_count = Math.min(
            1000,
            (Number(existing.containers_count) || 0) + (Number(draft.value.containers_count) || 0)
        );
        if (draft.value.package_buy_price !== '') {
            existing.package_buy_price = String(draft.value.package_buy_price);
        }
        existing.expiration_date = draft.value.expiration_date;
    } else {
        form.items.push({
            product_id: draft.value.product_id,
            batch_number: normalizedBatch,
            expiration_date: draft.value.expiration_date,
            containers_count: Number(draft.value.containers_count),
            base_quantity_per_container: String(draft.value.base_quantity_per_container),
            package_buy_price: draft.value.package_buy_price !== '' ? String(draft.value.package_buy_price) : '',
        });
    }

    draft.value = createDraft('');
    showCalculator.value = false;
    cartonsCount.value = 1;
    boxesPerCarton.value = 1;
    unitsPerBox.value = 1;
};

const editRow = (idx) => {
    const [removed] = form.items.splice(idx, 1);
    if (removed) {
        draft.value = { ...removed };
        draftError.value = '';
    }
};

const removeRow = (idx) => {
    form.items.splice(idx, 1);
};

const totalShipmentCost = computed(() => {
    let sum = 0;
    let hasAnyPrice = false;
    for (const item of form.items) {
        const line = Number(getItemLineTotal(item));
        if (line > 0) {
            sum += line;
            hasAnyPrice = true;
        }
    }
    return hasAnyPrice ? sum.toFixed(2) : null;
});

const serverErrors = computed(() => Object.values(form.errors));

const submit = () => {
    // Convenience: if table is empty and user filled the form, add it automatically
    if (form.items.length === 0) {
        if (!isDraftValid()) return;
        addToShipment();
    }

    form.post('/portal/inventory/receive');
};
</script>
