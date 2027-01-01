<template>
    <ClinicLayout :title="$t('New Stock Adjustment')">
        <div class="max-w-3xl mx-auto space-y-6 pb-12">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('New Stock Adjustment') }}
                    </h1>
                    <p class="text-xs text-stone-500 mt-0.5">
                        {{ $t('Adjust inventory quantities for opening stock or physical count corrections.') }}
                    </p>
                </div>
                <Link href="/portal/qty-adjustments" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    {{ $t('Back to Stock Adjustments') }}
                </Link>
            </div>

            <form @submit.prevent="submit" class="bg-white rounded-2xl border border-stone-200 p-6 shadow-2xs space-y-5">
                <!-- Adjustment Type -->
                <div>
                    <label class="block text-xs font-bold text-stone-700 mb-2">{{ $t('Adjustment Type') }} *</label>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="opt in typeOptions"
                            :key="opt.value"
                            type="button"
                            @click="form.adjustment_type = opt.value"
                            class="py-2.5 px-3 rounded-xl text-xs font-bold border transition"
                            :class="form.adjustment_type === opt.value
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                : 'bg-stone-50 text-stone-700 border-stone-200 hover:bg-stone-100'"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <!-- Product -->
                <div>
                    <label for="adj_product" class="block text-xs font-bold text-stone-700">{{ $t('Medication') }} *</label>
                    <select
                        id="adj_product"
                        v-model="form.product_id"
                        @change="onProductChange"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('Select Medication...') }}</option>
                        <option v-for="p in products" :key="p.id" :value="p.id">
                            {{ p.name }} ({{ p.sku }})
                        </option>
                    </select>
                    <p v-if="form.errors.product_id" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.product_id }}</p>
                </div>

                <!-- Decrease Batch Picker -->
                <div v-if="form.adjustment_type === 'decrease'">
                    <label for="adj_batch" class="block text-xs font-bold text-stone-700">{{ $t('Batch #') }} *</label>
                    <select
                        id="adj_batch"
                        v-model="form.inventory_batch_id"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('Select Sealed Batch...') }}</option>
                        <option v-for="b in productBatches" :key="b.id" :value="b.id">
                            {{ b.batch_number }} — {{ $t('Sealed') }}: {{ b.sealed_containers_count }} {{ b.expiration_date ? `(${b.expiration_date})` : '' }}
                        </option>
                    </select>
                    <p v-if="form.errors.inventory_batch_id" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.inventory_batch_id }}</p>
                </div>

                <!-- Opening Stock / Increase Batch Fields -->
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="adj_batch_num" class="block text-xs font-bold text-stone-700">{{ $t('Batch #') }} *</label>
                        <input
                            id="adj_batch_num"
                            v-model="form.batch_number"
                            type="text"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono uppercase"
                        />
                        <p v-if="form.errors.batch_number" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.batch_number }}</p>
                    </div>
                    <div>
                        <label for="adj_expiry" class="block text-xs font-bold text-stone-700">{{ $t('Expiration Date') }} *</label>
                        <input
                            id="adj_expiry"
                            v-model="form.expiration_date"
                            type="date"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono"
                        />
                        <p v-if="form.errors.expiration_date" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.expiration_date }}</p>
                    </div>
                </div>

                <!-- Quantities & Cost -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="adj_qty" class="block text-xs font-bold text-stone-700">{{ $t('Containers Count') }} *</label>
                        <input
                            id="adj_qty"
                            :value="form.containers_count"
                            @keydown="blockInvalidNumericKey($event, false)"
                            @input="form.containers_count = sanitizeNumericValue($event.target.value, { allowDecimal: false })"
                            type="text"
                            inputmode="numeric"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono"
                        />
                        <p v-if="form.errors.containers_count" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.containers_count }}</p>
                    </div>

                    <div v-if="form.adjustment_type !== 'decrease'">
                        <label for="adj_per" class="block text-xs font-bold text-stone-700">{{ $t('Content / Container') }}</label>
                        <input
                            id="adj_per"
                            :value="form.base_quantity_per_container"
                            @keydown="blockInvalidNumericKey($event, true)"
                            @input="form.base_quantity_per_container = sanitizeNumericValue($event.target.value, { maxDecimals: 4 })"
                            type="text"
                            inputmode="decimal"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono"
                        />
                    </div>

                    <div v-if="form.adjustment_type !== 'decrease'">
                        <label for="adj_cost" class="block text-xs font-bold text-stone-700">{{ $t('Unit Cost') }} ({{ currency }})</label>
                        <input
                            id="adj_cost"
                            :value="form.unit_cost"
                            @keydown="blockInvalidNumericKey($event, true)"
                            @input="form.unit_cost = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                            type="text"
                            inputmode="decimal"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono"
                        />
                        <p v-if="form.errors.unit_cost" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.unit_cost }}</p>
                    </div>
                </div>

                <!-- Mandatory Reason -->
                <div>
                    <label for="adj_reason" class="block text-xs font-bold text-stone-700">{{ $t('Reason (Required)') }} *</label>
                    <textarea
                        id="adj_reason"
                        v-model="form.reason"
                        rows="3"
                        required
                        :placeholder="$t('e.g. Initial clinic inventory count, physical audit correction...')"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                    <p v-if="form.errors.reason" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.reason }}</p>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <Link href="/portal/qty-adjustments" class="px-4 py-2.5 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200">
                        {{ $t('Cancel') }}
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                    >
                        {{ form.processing ? $t('Saving...') : $t('Save Adjustment') }}
                    </button>
                </div>
            </form>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    products: { type: Array, default: () => [] },
    batches: { type: Array, default: () => [] },
    selectedProductId: { type: String, default: '' },
    currency: { type: String, default: 'USD' },
});

const typeOptions = computed(() => [
    { value: 'opening_stock', label: trans('Opening Stock') },
    { value: 'increase', label: trans('Increase') },
    { value: 'decrease', label: trans('Decrease') },
]);

const form = useForm({
    adjustment_type: 'opening_stock',
    product_id: props.selectedProductId || '',
    inventory_batch_id: '',
    batch_number: '',
    expiration_date: '',
    containers_count: '1',
    base_quantity_per_container: '',
    unit_cost: '',
    reason: '',
});

const productBatches = computed(() =>
    props.batches.filter((b) => b.product_id === form.product_id)
);

const onProductChange = () => {
    form.inventory_batch_id = '';
    const p = props.products.find((x) => x.id === form.product_id);
    if (p) {
        form.base_quantity_per_container = p.packaging_factor || '1';
        form.unit_cost = p.default_purchase_price || '';
    }
};

const submit = () => {
    form.post('/portal/qty-adjustments');
};
</script>
