<template>
    <form @submit.prevent="submitForm(false)" class="space-y-6 pb-12">
        <!-- Validation Errors Summary -->
        <div v-if="errorMessages.length > 0" class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs text-rose-700 space-y-1">
            <p v-for="(err, idx) in errorMessages" :key="idx" class="font-semibold">{{ err }}</p>
        </div>

        <!-- 1. Invoice Header -->
        <div class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-2xs space-y-4">
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2.5">
                {{ $t('Invoice Details') }}
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label for="supplier_id" class="block text-xs font-bold text-stone-700 mb-1.5">
                        {{ $t('Supplier') }} <span class="text-rose-500">*</span>
                    </label>
                    <SearchableSelect
                        input-id="supplier_id"
                        v-model="form.supplier_id"
                        :options="supplierOptions"
                        :placeholder="$t('Search or select supplier...')"
                        :search-placeholder="$t('Search supplier by name or phone...')"
                        :error="form.errors.supplier_id"
                        required
                    />
                </div>

                <div>
                    <label for="invoice_date" class="block text-xs font-bold text-stone-700 mb-1.5">
                        {{ $t('Invoice Date') }} <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="invoice_date"
                        v-model="form.invoice_date"
                        type="date"
                        required
                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>
            </div>

            <div>
                <label for="notes" class="block text-xs font-bold text-stone-700 mb-1.5">
                    {{ $t('Notes') }}
                </label>
                <input
                    id="notes"
                    v-model="form.notes"
                    type="text"
                    :placeholder="$t('Optional invoice notes...')"
                    class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
            </div>
        </div>

        <!-- 2. Quick Medication Search & Items Table -->
        <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-visible">
            <div class="p-4 sm:p-5 border-b border-stone-100 space-y-2">
                <label for="quick_add_product" class="block text-xs font-extrabold uppercase tracking-wider text-stone-700">
                    {{ $t('Add Medications to Invoice') }}
                </label>
                <p class="text-[11px] text-stone-500">
                    {{ $t('Search by medication name or SKU. Selecting an already-added medication increments its quantity automatically.') }}
                </p>
                <ProductSelect
                    input-id="quick_add_product"
                    :model-value="pickerValue"
                    @update:model-value="onPickProduct"
                    :products="products"
                    :placeholder="$t('Click to search and add medication...')"
                />
            </div>

            <div v-if="form.items.length === 0" class="px-6 py-12 text-center text-xs text-stone-400">
                {{ $t('No items added yet. Search and select a medication above to add it.') }}
            </div>

            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-100 text-xs">
                    <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                        <tr>
                            <th class="px-3 py-2.5 text-start">{{ $t('Medication') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Qty (Containers)') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Content / Container') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Container Price') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Batch #') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Expiration') }}</th>
                            <th class="px-3 py-2.5 text-start min-w-[240px]">{{ $t('Tax') }}</th>
                            <th class="px-3 py-2.5 text-end">{{ $t('Line Total') }}</th>
                            <th class="px-3 py-2.5 text-end">{{ $t('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="(item, idx) in form.items" :key="item._key" class="hover:bg-stone-50/50 align-top">
                            <td class="px-3 py-2.5 min-w-[160px]">
                                <span class="font-bold text-stone-900 block">{{ getProduct(item.product_id)?.name }}</span>
                                <span class="text-[11px] text-stone-400 tabular-nums" dir="ltr">{{ getProduct(item.product_id)?.sku }}</span>
                            </td>

                            <td class="px-3 py-2.5">
                                <div class="inline-flex items-center border border-stone-300 rounded-lg overflow-hidden bg-white">
                                    <button
                                        type="button"
                                        @click="stepQty(idx, -1)"
                                        class="px-2 py-1.5 text-stone-600 hover:bg-stone-100 font-bold"
                                    >
                                        -
                                    </button>
                                    <input
                                        :value="item.containers_count"
                                        @keydown="blockInvalidNumericKey($event, { allowDecimal: false })"
                                        @input="onQtyInput(idx, $event.target.value)"
                                        type="text"
                                        inputmode="numeric"
                                        dir="ltr"
                                        class="w-12 text-center py-1.5 text-xs tabular-nums text-stone-900 focus:outline-none"
                                    />
                                    <button
                                        type="button"
                                        @click="stepQty(idx, 1)"
                                        class="px-2 py-1.5 text-stone-600 hover:bg-stone-100 font-bold"
                                    >
                                        +
                                    </button>
                                </div>
                            </td>

                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-1">
                                    <input
                                        :value="item.base_quantity_per_container"
                                        @keydown="blockInvalidNumericKey($event)"
                                        @input="item.base_quantity_per_container = sanitizeNumericValue($event.target.value)"
                                        type="text"
                                        inputmode="decimal"
                                        dir="ltr"
                                        class="w-20 rounded-lg border border-stone-300 px-2 py-1.5 text-xs tabular-nums text-stone-900"
                                    />
                                    <span class="text-[11px] text-stone-500">{{ getProduct(item.product_id)?.base_unit }}</span>
                                </div>
                            </td>

                            <td class="px-3 py-2.5">
                                <input
                                    :value="item.unit_price"
                                    @keydown="blockInvalidNumericKey($event)"
                                    @input="item.unit_price = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                    type="text"
                                    inputmode="decimal"
                                    dir="ltr"
                                    class="w-24 rounded-lg border border-stone-300 px-2 py-1.5 text-xs tabular-nums text-stone-900"
                                />
                            </td>

                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-1">
                                    <input
                                        v-model="item.batch_number"
                                        type="text"
                                        placeholder="LOT-..."
                                        dir="ltr"
                                        class="w-24 rounded-lg border border-stone-300 px-2 py-1.5 text-xs uppercase text-stone-900"
                                    />
                                    <button
                                        type="button"
                                        @click="generateBatch(idx)"
                                        class="px-2 py-1.5 rounded-lg border border-stone-300 bg-stone-50 hover:bg-stone-100 text-[10px] font-bold text-stone-700"
                                    >
                                        {{ $t('Auto') }}
                                    </button>
                                </div>
                            </td>

                            <td class="px-3 py-2.5">
                                <input
                                    v-model="item.expiration_date"
                                    type="date"
                                    class="w-36 rounded-lg border border-stone-300 px-2 py-1.5 text-xs text-stone-900"
                                />
                            </td>

                            <td class="px-3 py-2.5">
                                <select
                                    v-model="item.tax_id"
                                    class="min-w-[230px] w-full rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 text-xs text-stone-900"
                                >
                                    <option value="">{{ $t('No Tax (0%)') }}</option>
                                    <option v-for="tax in taxes" :key="tax.id" :value="tax.id">
                                        {{ tax.name }} ({{ tax.type === 'fixed' ? `${tax.rate} ${currency}` : `${tax.rate}%` }})
                                    </option>
                                </select>
                            </td>

                            <td class="px-3 py-2.5 text-end tabular-nums whitespace-nowrap">
                                <span class="font-bold text-emerald-700 block" dir="ltr">{{ calcLine(idx).lineTotal.toFixed(2) }} {{ currency }}</span>
                                <span v-if="calcLine(idx).lineTax > 0" class="text-[10px] text-stone-400" dir="ltr">
                                    {{ $t('Tax') }}: {{ calcLine(idx).lineTax.toFixed(2) }}
                                </span>
                            </td>

                            <td class="px-3 py-2.5 text-end">
                                <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="splitBatchRow(idx)"
                                        class="text-[11px] font-bold text-emerald-700 hover:underline"
                                    >
                                        + {{ $t('Split Batch') }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeRow(idx)"
                                        class="text-[11px] font-bold text-rose-600 hover:underline"
                                    >
                                        {{ $t('Remove') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Discount, Totals & Payment -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Discount & Immediate Payment -->
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                    {{ $t('Invoice Discount & Payment') }}
                </h2>

                <div>
                    <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Saved Discount Rule') }}</label>
                    <select
                        v-model="form.discount_id"
                        @change="onSavedDiscountChange"
                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('None / Manual Discount') }}</option>
                        <option v-for="disc in discounts" :key="disc.id" :value="disc.id">
                            {{ disc.name }} ({{ disc.type === 'percentage' ? `${disc.value}%` : `${disc.value} ${currency}` }})
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Discount Type') }}</label>
                        <select
                            v-model="form.discount_type"
                            :disabled="Boolean(form.discount_id)"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 disabled:bg-stone-50"
                        >
                            <option value="">{{ $t('No Discount') }}</option>
                            <option value="percentage">{{ $t('Percentage') }} (%)</option>
                            <option value="fixed">{{ $t('Fixed Amount') }} ({{ currency }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Discount Value') }}</label>
                        <input
                            :value="form.discount_value"
                            :disabled="Boolean(form.discount_id) || !form.discount_type"
                            @keydown="blockInvalidNumericKey($event)"
                            @input="form.discount_value = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                            type="text"
                            inputmode="decimal"
                            placeholder="0.00"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono text-stone-900 disabled:bg-stone-50"
                        />
                    </div>
                </div>

                <!-- Payment Status & Conditional Due Date / Initial Payment -->
                <div class="pt-3 border-t border-stone-100 space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1.5">
                            {{ $t('Payment Status') }}
                        </label>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                type="button"
                                @click="paymentMode = 'unpaid'"
                                class="px-3 py-2 rounded-xl text-xs font-bold border transition"
                                :class="paymentMode === 'unpaid' ? 'bg-stone-900 text-white border-stone-900' : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                            >
                                {{ $t('Deferred (Unpaid)') }}
                            </button>
                            <button
                                type="button"
                                @click="paymentMode = 'partial'"
                                class="px-3 py-2 rounded-xl text-xs font-bold border transition"
                                :class="paymentMode === 'partial' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                            >
                                {{ $t('Partial') }}
                            </button>
                            <button
                                type="button"
                                @click="paymentMode = 'paid'"
                                class="px-3 py-2 rounded-xl text-xs font-bold border transition"
                                :class="paymentMode === 'paid' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                            >
                                {{ $t('Paid') }}
                            </button>
                        </div>
                    </div>

                    <div v-if="paymentMode === 'unpaid'">
                        <label for="due_date" class="block text-xs font-bold text-stone-700 mb-1">
                            {{ $t('Payment Due Date') }}
                        </label>
                        <input
                            id="due_date"
                            v-model="form.due_date"
                            type="date"
                            class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div v-else-if="paymentMode === 'partial'" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Paid Amount') }}</label>
                            <input
                                :value="form.initial_payment_amount"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.initial_payment_amount = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs tabular-nums text-stone-900"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Payment Method') }}</label>
                            <select
                                v-model="form.initial_payment_method"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                            >
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="due_date" class="block text-xs font-bold text-stone-700 mb-1">
                                {{ $t('Payment Due Date') }}
                            </label>
                            <input
                                id="due_date"
                                v-model="form.due_date"
                                type="date"
                                class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>
                    </div>

                    <div v-else class="space-y-2.5">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Payment Method') }}</label>
                            <select
                                v-model="form.initial_payment_method"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900"
                            >
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                        <p class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl px-3 py-2">
                            {{ $t('Full invoice amount will be recorded as paid upon posting.') }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Totals Summary & Actions -->
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs flex flex-col justify-between space-y-4">
                <div class="space-y-2.5 text-xs">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Invoice Summary') }}
                    </h2>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Subtotal') }}</span>
                        <span class="font-mono font-bold text-stone-900">{{ summary.subtotal.toFixed(2) }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Discount') }}</span>
                        <span class="font-mono font-bold text-rose-600">- {{ summary.discount.toFixed(2) }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Tax') }}</span>
                        <span class="font-mono font-bold text-stone-900">+ {{ summary.tax.toFixed(2) }} {{ currency }}</span>
                    </div>
                    <div class="pt-2 border-t border-stone-200 flex justify-between text-sm font-extrabold text-stone-900">
                        <span>{{ $t('Total Amount') }}</span>
                        <span class="font-mono text-emerald-700">{{ summary.total.toFixed(2) }} {{ currency }}</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-stone-100 flex flex-wrap items-center justify-end gap-2.5">
                    <Link
                        href="/portal/purchases"
                        class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition"
                    >
                        {{ $t('Cancel') }}
                    </Link>
                    <button
                        type="button"
                        @click="submitForm(false)"
                        :disabled="form.processing || form.items.length === 0"
                        class="px-4 py-2.5 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200 border border-stone-300 transition disabled:opacity-50"
                    >
                        {{ $t('Save as Draft') }}
                    </button>
                    <button
                        type="button"
                        @click="submitForm(true)"
                        :disabled="form.processing || form.items.length === 0"
                        class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition disabled:opacity-50"
                    >
                        {{ form.processing ? $t('Saving...') : $t('Save & Post to Inventory') }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import ProductSelect from '@/Components/ProductSelect.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    invoice: { type: Object, default: null },
    suppliers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    selectedProductId: { type: String, default: '' },
});

let rowSeq = 0;
const nextKey = () => `row-${++rowSeq}`;
const paymentMode = ref('unpaid');

const getProduct = (id) => props.products.find((p) => p.id === id) || null;
const getTaxRule = (taxId) => {
    const t = props.taxes.find((tx) => tx.id === taxId);
    return t ? { rate: Number(t.rate) || 0, type: t.type || 'percentage' } : { rate: 0, type: 'percentage' };
};

const makeItemRow = (productId, overrides = {}) => {
    const p = getProduct(productId);
    const factor = Number(p?.packaging_factor || 1);
    return {
        _key: nextKey(),
        product_id: productId,
        containers_count: 1,
        base_quantity_per_container: factor > 0 ? String(factor) : '1',
        unit_price: p?.default_purchase_price || '0.00',
        tax_id: p?.tax_id || '',
        batch_number: '',
        expiration_date: '',
        ...overrides,
    };
};

const initialItems = props.invoice?.items?.length
    ? props.invoice.items.map((i) => ({
          _key: nextKey(),
          product_id: i.product_id,
          containers_count: Number(i.containers_count || 1),
          base_quantity_per_container: String(i.base_quantity_per_container || '1'),
          unit_price: String(i.unit_price || '0.00'),
          tax_id: i.tax_id || '',
          batch_number: i.batch_number || '',
          expiration_date: i.expiration_date || '',
      }))
    : props.selectedProductId
      ? [makeItemRow(props.selectedProductId)]
      : [];

const form = useForm({
    supplier_id: props.invoice?.supplier_id || '',
    supplier_invoice_number: props.invoice?.supplier_invoice_number || '',
    invoice_date: props.invoice?.invoice_date || new Date().toISOString().slice(0, 10),
    due_date: props.invoice?.due_date || '',
    discount_id: props.invoice?.discount_id || '',
    discount_type: props.invoice?.discount_type || '',
    discount_value: props.invoice?.discount_value && Number(props.invoice.discount_value) > 0
        ? String(props.invoice.discount_value)
        : '',
    notes: props.invoice?.notes || '',
    save_and_post: false,
    initial_payment_amount: '',
    initial_payment_method: 'cash',
    items: initialItems,
});

const supplierOptions = computed(() =>
    props.suppliers.map((s) => ({
        value: s.id,
        label: s.name,
        sublabel: s.phone || s.contact_person || '',
    }))
);

const pickerValue = ref('');

const onPickProduct = (productId) => {
    if (!productId) return;
    const existing = form.items.find((i) => i.product_id === productId);
    if (existing) {
        existing.containers_count = Math.min(1000, (Number(existing.containers_count) || 0) + 1);
    } else {
        form.items.push(makeItemRow(productId));
    }
    pickerValue.value = '';
};

const stepQty = (idx, delta) => {
    const row = form.items[idx];
    if (!row) return;
    const next = Math.max(1, Math.min(1000, (Number(row.containers_count) || 1) + delta));
    row.containers_count = next;
};

const onQtyInput = (idx, raw) => {
    const clean = sanitizeNumericValue(raw, { allowDecimal: false });
    const num = Number(clean);
    form.items[idx].containers_count = clean === '' ? '' : Math.min(1000, Math.max(1, num));
};

const splitBatchRow = (idx) => {
    const src = form.items[idx];
    if (!src) return;
    form.items.splice(idx + 1, 0, makeItemRow(src.product_id, {
        containers_count: 1,
        base_quantity_per_container: src.base_quantity_per_container,
        unit_price: src.unit_price,
        tax_id: src.tax_id,
    }));
};

const removeRow = (idx) => {
    form.items.splice(idx, 1);
};

const generateBatch = (idx) => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    const rand = Math.random().toString(36).substring(2, 6).toUpperCase();
    form.items[idx].batch_number = `LOT-${y}${m}${d}-${rand}`;
};

const onSavedDiscountChange = () => {
    if (!form.discount_id) {
        return;
    }
    const disc = props.discounts.find((d) => d.id === form.discount_id);
    if (disc) {
        form.discount_type = disc.type;
        form.discount_value = disc.value;
    }
};

const summary = computed(() => {
    const lineSubs = form.items.map((i) => (Number(i.containers_count) || 0) * (Number(i.unit_price) || 0));
    const subtotal = lineSubs.reduce((a, b) => a + b, 0);

    let discount = 0;
    const dVal = Number(form.discount_value) || 0;
    if (subtotal > 0 && form.discount_type && dVal > 0) {
        discount = form.discount_type === 'percentage' ? (subtotal * dVal) / 100 : dVal;
        discount = Math.min(subtotal, Math.max(0, discount));
    }

    let tax = 0;
    const lineResults = lineSubs.map((lineSub, idx) => {
        const lineDisc = subtotal > 0 ? discount * (lineSub / subtotal) : 0;
        const lineNet = Math.max(0, lineSub - lineDisc);
        const qty = Number(form.items[idx].containers_count) || 0;
        const taxRule = getTaxRule(form.items[idx].tax_id);
        const lineTax = taxRule.type === 'fixed'
            ? taxRule.rate * qty
            : (lineNet * taxRule.rate) / 100;
        tax += lineTax;
        return {
            lineSub,
            lineTax,
            lineTotal: lineNet + lineTax,
        };
    });

    const total = Math.max(0, subtotal - discount + tax);
    return { subtotal, discount, tax, total, lineResults };
});

const calcLine = (idx) => summary.value.lineResults[idx] || { lineSub: 0, lineTax: 0, lineTotal: 0 };

const errorMessages = computed(() => Object.values(form.errors));

const submitForm = (saveAndPost) => {
    form.save_and_post = saveAndPost;
    if (paymentMode.value === 'paid') {
        form.due_date = '';
        form.initial_payment_amount = saveAndPost ? summary.value.total.toFixed(2) : '';
    } else if (paymentMode.value === 'unpaid') {
        form.initial_payment_amount = '';
    }

    form.items.forEach((item) => {
        if (!item.containers_count || Number(item.containers_count) < 1) {
            item.containers_count = 1;
        }
    });

    if (props.invoice?.id) {
        form.put(`/portal/purchases/${props.invoice.id}`);
        return;
    }

    form.post('/portal/purchases');
};
</script>
