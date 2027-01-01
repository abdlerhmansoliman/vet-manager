<template>
    <form @submit.prevent="submit(false)" class="space-y-6 pb-12">
        <!-- Mode & Header Details -->
        <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 pb-3">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="isModeLocked"
                        @click="switchMode('invoice_linked')"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition"
                        :class="form.return_mode === 'invoice_linked'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'bg-stone-100 text-stone-600 hover:bg-stone-200 disabled:opacity-50'"
                    >
                        {{ $t('Invoice-Linked Return') }}
                    </button>
                    <button
                        type="button"
                        :disabled="isModeLocked"
                        @click="switchMode('standalone')"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition"
                        :class="form.return_mode === 'standalone'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'bg-stone-100 text-stone-600 hover:bg-stone-200 disabled:opacity-50'"
                    >
                        {{ $t('Standalone Return') }}
                    </button>
                </div>

                <span class="text-[11px] text-stone-500">
                    {{ form.return_mode === 'invoice_linked'
                        ? $t('Only sealed containers from the selected purchase invoice can be returned.')
                        : $t('Return any available sealed batch directly to a supplier.') }}
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <!-- Invoice selector (Invoice-Linked) -->
                <div v-if="form.return_mode === 'invoice_linked'" class="md:col-span-2">
                    <label for="purchase_invoice_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Purchase Invoice') }} *
                    </label>
                    <select
                        id="purchase_invoice_id"
                        v-model="form.purchase_invoice_id"
                        :disabled="isEdit"
                        @change="loadInvoiceItems(form.purchase_invoice_id)"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900 disabled:bg-stone-50"
                    >
                        <option value="">{{ $t('Select a posted purchase invoice...') }}</option>
                        <option v-for="inv in returnableInvoices" :key="inv.id" :value="inv.id">
                            {{ inv.invoice_number }} — {{ inv.supplier_name }} ({{ inv.invoice_date }}) — {{ inv.total_amount }} {{ currency }}
                        </option>
                    </select>
                    <p v-if="form.errors.purchase_invoice_id" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.purchase_invoice_id }}
                    </p>
                </div>

                <!-- Supplier selector (Standalone) -->
                <div v-else class="md:col-span-2">
                    <label for="supplier_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Supplier') }} *
                    </label>
                    <select
                        id="supplier_id"
                        v-model="form.supplier_id"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900"
                    >
                        <option value="">{{ $t('Select Supplier...') }}</option>
                        <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">{{ sup.name }}</option>
                    </select>
                    <p v-if="form.errors.supplier_id" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.supplier_id }}
                    </p>
                </div>

                <div>
                    <label for="return_date" class="block text-xs font-bold text-stone-700">
                        {{ $t('Return Date') }} *
                    </label>
                    <input
                        id="return_date"
                        v-model="form.return_date"
                        type="date"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                    <p v-if="form.errors.return_date" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.return_date }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="reason" class="block text-xs font-bold text-stone-700">{{ $t('Return Reason') }}</label>
                    <input
                        id="reason"
                        v-model="form.reason"
                        type="text"
                        :placeholder="$t('e.g. Expired batch, supplier recall, damaged packaging...')"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                </div>
                <div>
                    <label for="notes" class="block text-xs font-bold text-stone-700">{{ $t('Notes') }}</label>
                    <input
                        id="notes"
                        v-model="form.notes"
                        type="text"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                </div>
            </div>
        </div>

        <!-- INVOICE-LINKED ITEMS TABLE -->
        <div v-if="form.return_mode === 'invoice_linked'" class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                    {{ $t('Invoice Items Available for Return') }}
                </h2>
                <span v-if="invoiceMeta" class="text-xs text-stone-500">
                    {{ $t('Invoice Remaining Balance') }}:
                    <strong class="font-mono text-stone-900">{{ invoiceMeta.remaining_amount }} {{ currency }}</strong>
                </span>
            </div>

            <div v-if="loadingInvoice" class="py-8 text-center text-xs text-stone-500">
                {{ $t('Loading invoice items...') }}
            </div>

            <div v-else-if="linkedRows.length === 0" class="py-8 text-center text-xs text-stone-400">
                {{ $t('Select a posted purchase invoice to load its returnable items.') }}
            </div>

            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-100 text-xs">
                    <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                        <tr>
                            <th class="px-3 py-2.5 text-start">{{ $t('Include') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Medication') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Batch #') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Purchased / Returned') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Sealed Stock') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Return Qty') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Unit Price') }}</th>
                            <th class="px-3 py-2.5 text-end">{{ $t('Line Total') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="row in linkedRows" :key="row.purchase_invoice_item_id" :class="{ 'opacity-50': row.max_returnable_containers === 0 }">
                            <td class="px-3 py-2.5">
                                <input
                                    type="checkbox"
                                    v-model="row.selected"
                                    :disabled="row.max_returnable_containers === 0"
                                    class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="font-bold text-stone-900 block">{{ row.product_name }}</span>
                                <span class="text-[11px] font-mono text-stone-400">{{ row.product_sku }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono">
                                <span class="text-stone-800 block">{{ row.batch_number || '—' }}</span>
                                <span v-if="row.expiration_date" class="text-[11px]" :class="row.is_expired ? 'text-rose-600 font-bold' : 'text-stone-400'">
                                    {{ row.expiration_date }} {{ row.is_expired ? `(${$t('Expired')})` : '' }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-mono">
                                {{ row.purchased_containers }} / <span class="text-amber-700">{{ row.previously_returned_containers }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono font-bold" :class="row.available_sealed_containers > 0 ? 'text-emerald-700' : 'text-rose-600'">
                                {{ row.available_sealed_containers }}
                            </td>
                            <td class="px-3 py-2.5">
                                <input
                                    :value="row.return_qty"
                                    :disabled="!row.selected || row.max_returnable_containers === 0"
                                    @keydown="blockInvalidNumericKey($event, false)"
                                    @input="onLinkedQtyInput(row, $event.target.value)"
                                    type="text"
                                    inputmode="numeric"
                                    class="w-20 rounded-lg border border-stone-300 px-2.5 py-1.5 text-xs font-mono disabled:bg-stone-100"
                                />
                                <span class="block text-[10px] text-stone-400 mt-0.5">
                                    {{ $t('Max') }}: {{ row.max_returnable_containers }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-mono">
                                {{ row.unit_price }} {{ currency }}
                            </td>
                            <td class="px-3 py-2.5 text-end font-mono font-bold text-emerald-700">
                                {{ row.selected ? computeLinkedLinePreview(row).line_total : '0.00' }} {{ currency }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="form.errors.items" class="text-xs text-rose-600 font-semibold">{{ form.errors.items }}</p>
        </div>

        <!-- STANDALONE ITEMS -->
        <div v-else class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                    {{ $t('Standalone Return Items (By Batch)') }}
                </h2>
                <div class="relative w-full sm:w-80">
                    <input
                        v-model="batchSearch"
                        type="search"
                        :placeholder="$t('Search product or batch # to add...')"
                        class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                    <div
                        v-if="batchSearch.trim() !== '' && filteredBatches.length > 0"
                        class="absolute z-20 mt-1 w-full bg-white border border-stone-200 rounded-xl shadow-lg max-h-60 overflow-y-auto divide-y divide-stone-100"
                    >
                        <button
                            v-for="b in filteredBatches"
                            :key="b.id"
                            type="button"
                            @click="addStandaloneBatch(b)"
                            class="w-full text-start px-3.5 py-2.5 hover:bg-emerald-50 transition text-xs"
                        >
                            <div class="flex justify-between font-bold text-stone-900">
                                <span>{{ b.product_name }}</span>
                                <span class="font-mono text-emerald-700">{{ b.sealed_containers_count }} {{ $t('Sealed') }}</span>
                            </div>
                            <div class="text-[11px] font-mono text-stone-500 mt-0.5">
                                {{ b.batch_number }}
                                <span v-if="b.expiration_date"> — {{ b.expiration_date }}</span>
                                <span v-if="b.is_expired" class="text-rose-600 font-bold"> ({{ $t('Expired') }})</span>
                                <span class="ms-1 px-1.5 py-0.5 rounded bg-stone-100 text-stone-600 font-sans text-[10px] font-semibold">
                                    {{ b.source_type === 'purchase_invoice' ? $t('Purchase Invoice') : $t('Stock Adjustment') }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="standaloneRows.length === 0" class="py-8 text-center text-xs text-stone-400">
                {{ $t('Search above to add sealed batches to return.') }}
            </div>

            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-100 text-xs">
                    <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                        <tr>
                            <th class="px-3 py-2.5 text-start">{{ $t('Medication & Batch') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Available') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Return Qty') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Unit Price') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Tax') }}</th>
                            <th class="px-3 py-2.5 text-end">{{ $t('Line Total') }}</th>
                            <th class="px-3 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="(row, idx) in standaloneRows" :key="row.inventory_batch_id">
                            <td class="px-3 py-2.5">
                                <span class="font-bold text-stone-900 block">{{ row.product_name }}</span>
                                <span class="text-[11px] font-mono text-stone-500">
                                    {{ row.batch_number }}
                                    <span v-if="row.expiration_date"> ({{ row.expiration_date }})</span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-mono font-bold text-emerald-700">{{ row.max_qty }}</td>
                            <td class="px-3 py-2.5">
                                <input
                                    :value="row.containers_count"
                                    @keydown="blockInvalidNumericKey($event, false)"
                                    @input="onStandaloneQtyInput(row, $event.target.value)"
                                    type="text"
                                    inputmode="numeric"
                                    class="w-20 rounded-lg border border-stone-300 px-2.5 py-1.5 text-xs font-mono"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <input
                                    :value="row.unit_price"
                                    @keydown="blockInvalidNumericKey($event, true)"
                                    @input="row.unit_price = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                    type="text"
                                    inputmode="decimal"
                                    class="w-24 rounded-lg border border-stone-300 px-2.5 py-1.5 text-xs font-mono"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <select v-model="row.tax_id" class="rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 text-xs">
                                    <option value="">{{ $t('No Tax') }}</option>
                                    <option v-for="t in taxes" :key="t.id" :value="t.id">{{ t.name }}</option>
                                </select>
                            </td>
                            <td class="px-3 py-2.5 text-end font-mono font-bold text-emerald-700">
                                {{ computeStandaloneLineTotal(row) }} {{ currency }}
                            </td>
                            <td class="px-3 py-2.5 text-end">
                                <button type="button" @click="standaloneRows.splice(idx, 1)" class="text-rose-600 hover:text-rose-800 font-bold">
                                    &times;
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="form.errors.items" class="text-xs text-rose-600 font-semibold">{{ form.errors.items }}</p>
        </div>

        <!-- Totals & Settlement Preview -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                    {{ $t('Settlement & Refund Options') }}
                </h2>

                <!-- Standalone Discount -->
                <div v-if="form.return_mode === 'standalone'" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Discount Type') }}</label>
                        <select v-model="form.discount_type" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="">{{ $t('None') }}</option>
                            <option value="percentage">{{ $t('Percentage (%)') }}</option>
                            <option value="fixed">{{ $t('Fixed Amount') }}</option>
                        </select>
                    </div>
                    <div v-if="form.discount_type">
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Discount Value') }}</label>
                        <input
                            :value="form.discount_value"
                            @keydown="blockInvalidNumericKey($event, true)"
                            @input="form.discount_value = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono"
                        />
                    </div>
                </div>

                <!-- Refund mode when posting immediately -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Refund Mode (on Post)') }}</label>
                        <select v-model="form.payment_mode" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="unpaid">{{ $t('Deferred (Receivable)') }}</option>
                            <option value="paid">{{ $t('Full Refund Received') }}</option>
                            <option value="partial">{{ $t('Partial Refund Received') }}</option>
                        </select>
                    </div>
                    <div v-if="form.payment_mode === 'partial'">
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Refund Amount') }}</label>
                        <input
                            :value="form.initial_payment_amount"
                            @keydown="blockInvalidNumericKey($event, true)"
                            @input="form.initial_payment_amount = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono"
                        />
                    </div>
                    <div v-if="form.payment_mode !== 'unpaid'">
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Payment Method') }}</label>
                        <select v-model="form.initial_payment_method" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="cash">{{ $t('Cash') }}</option>
                            <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                            <option value="card">{{ $t('Card') }}</option>
                            <option value="check">{{ $t('Check') }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-2.5 text-xs">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                    {{ $t('Return Summary') }}
                </h2>
                <div class="flex justify-between text-stone-600">
                    <span>{{ $t('Subtotal') }}</span>
                    <span class="font-mono font-bold text-stone-900">{{ summary.subtotal }} {{ currency }}</span>
                </div>
                <div class="flex justify-between text-stone-600">
                    <span>{{ $t('Discount') }}</span>
                    <span class="font-mono font-bold text-rose-600">- {{ summary.discount_amount }} {{ currency }}</span>
                </div>
                <div class="flex justify-between text-stone-600">
                    <span>{{ $t('Tax') }}</span>
                    <span class="font-mono font-bold text-stone-900">+ {{ summary.tax_amount }} {{ currency }}</span>
                </div>
                <div class="pt-2 border-t border-stone-200 flex justify-between text-sm font-extrabold text-stone-900">
                    <span>{{ $t('Total Return') }}</span>
                    <span class="font-mono">{{ summary.total_amount }} {{ currency }}</span>
                </div>
                <div v-if="form.return_mode === 'invoice_linked' && invoiceMeta" class="flex justify-between text-sky-700 font-bold">
                    <span>{{ $t('Estimated Credit Offset') }}</span>
                    <span class="font-mono">{{ summary.estimated_credit }} {{ currency }}</span>
                </div>
                <div v-if="form.return_mode === 'invoice_linked' && invoiceMeta" class="flex justify-between text-emerald-700 font-extrabold">
                    <span>{{ $t('Estimated Refundable') }}</span>
                    <span class="font-mono">{{ summary.estimated_refundable }} {{ currency }}</span>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <Link href="/portal/purchase-returns" class="px-4 py-2.5 rounded-xl text-xs font-bold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50">
                {{ $t('Cancel') }}
            </Link>
            <button
                type="submit"
                :disabled="form.processing"
                class="px-5 py-2.5 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200 transition"
            >
                {{ $t('Save as Draft') }}
            </button>
            <button
                type="button"
                @click="submit(true)"
                :disabled="form.processing"
                class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
            >
                {{ $t('Save & Post Return') }}
            </button>
        </div>
    </form>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    invoiceReturn: { type: Object, default: null },
    initialInvoiceData: { type: Object, default: null },
    selectedPurchaseInvoiceId: { type: String, default: '' },
    suppliers: { type: Array, default: () => [] },
    returnableInvoices: { type: Array, default: () => [] },
    returnableBatches: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});

const isEdit = computed(() => Boolean(props.invoiceReturn?.id));
const isModeLocked = computed(() => isEdit.value || Boolean(props.selectedPurchaseInvoiceId));

const form = useForm({
    return_mode: props.invoiceReturn?.return_mode
        || (props.selectedPurchaseInvoiceId ? 'invoice_linked' : 'invoice_linked'),
    purchase_invoice_id: props.invoiceReturn?.purchase_invoice_id || props.selectedPurchaseInvoiceId || '',
    supplier_id: props.invoiceReturn?.supplier_id || '',
    return_date: props.invoiceReturn?.return_date || new Date().toISOString().slice(0, 10),
    discount_type: props.invoiceReturn?.discount_type || '',
    discount_value: props.invoiceReturn?.discount_value || '0',
    reason: props.invoiceReturn?.reason || '',
    notes: props.invoiceReturn?.notes || '',
    save_and_post: false,
    payment_mode: 'unpaid',
    initial_payment_amount: '0',
    initial_payment_method: 'cash',
    initial_payment_reference: '',
    items: [],
});

const loadingInvoice = ref(false);
const invoiceMeta = ref(props.initialInvoiceData || null);
const linkedRows = ref([]);
const standaloneRows = ref([]);
const batchSearch = ref('');

const hydrateLinkedRows = (data) => {
    invoiceMeta.value = data;
    const existingByItemId = new Map(
        (props.invoiceReturn?.items || []).map((i) => [i.purchase_invoice_item_id, i])
    );

    linkedRows.value = (data?.items || []).map((item) => {
        const existing = existingByItemId.get(item.purchase_invoice_item_id);
        return {
            ...item,
            selected: Boolean(existing) || (item.max_returnable_containers > 0 && !isEdit.value && (data.items || []).length === 1),
            return_qty: existing ? String(existing.containers_count) : String(Math.min(1, item.max_returnable_containers)),
        };
    });
};

const hydrateStandaloneRows = () => {
    if (!props.invoiceReturn || props.invoiceReturn.return_mode !== 'standalone') return;
    const batchMap = new Map(props.returnableBatches.map((b) => [b.id, b]));
    standaloneRows.value = (props.invoiceReturn.items || []).map((item) => {
        const b = batchMap.get(item.inventory_batch_id);
        return {
            product_id: item.product_id,
            product_name: item.product_name,
            inventory_batch_id: item.inventory_batch_id,
            batch_number: item.batch_number,
            expiration_date: item.expiration_date,
            max_qty: b ? b.sealed_containers_count : item.containers_count,
            containers_count: String(item.containers_count),
            unit_price: String(item.unit_price),
            tax_id: item.tax_id || '',
        };
    });
};

onMounted(() => {
    if (props.initialInvoiceData) {
        hydrateLinkedRows(props.initialInvoiceData);
    }
    hydrateStandaloneRows();
});

const switchMode = (mode) => {
    if (isModeLocked.value) return;
    form.return_mode = mode;
    form.clearErrors();
};

const loadInvoiceItems = async (invoiceId) => {
    if (!invoiceId) {
        invoiceMeta.value = null;
        linkedRows.value = [];
        return;
    }
    loadingInvoice.value = true;
    try {
        const res = await fetch(`/portal/purchase-returns/invoices/${invoiceId}/returnable-items`, {
            headers: { Accept: 'application/json' },
        });
        const json = await res.json();
        hydrateLinkedRows(json.data);
    } finally {
        loadingInvoice.value = false;
    }
};

const onLinkedQtyInput = (row, rawVal) => {
    let cleaned = sanitizeNumericValue(rawVal, { allowDecimal: false });
    const num = parseInt(cleaned || '0', 10);
    if (num > row.max_returnable_containers) {
        cleaned = String(row.max_returnable_containers);
    }
    row.return_qty = cleaned;
};

const onStandaloneQtyInput = (row, rawVal) => {
    let cleaned = sanitizeNumericValue(rawVal, { allowDecimal: false });
    const num = parseInt(cleaned || '0', 10);
    if (num > row.max_qty) {
        cleaned = String(row.max_qty);
    }
    row.containers_count = cleaned;
};

const filteredBatches = computed(() => {
    const q = batchSearch.value.trim().toLowerCase();
    if (!q) return [];
    const selectedIds = new Set(standaloneRows.value.map((r) => r.inventory_batch_id));
    return props.returnableBatches
        .filter((b) => !selectedIds.has(b.id))
        .filter((b) =>
            (b.product_name || '').toLowerCase().includes(q)
            || (b.batch_number || '').toLowerCase().includes(q)
            || (b.product_sku || '').toLowerCase().includes(q)
        )
        .slice(0, 15);
});

const addStandaloneBatch = (b) => {
    standaloneRows.value.push({
        product_id: b.product_id,
        product_name: b.product_name,
        inventory_batch_id: b.id,
        batch_number: b.batch_number,
        expiration_date: b.expiration_date,
        max_qty: b.sealed_containers_count,
        containers_count: '1',
        unit_price: b.unit_cost_per_container || '0.00',
        tax_id: b.tax_id || '',
    });
    batchSearch.value = '';
};

const computeLinkedLinePreview = (row) => {
    const qty = Math.max(0, parseInt(row.return_qty || '0', 10));
    const origQty = Math.max(1, parseInt(row.purchased_containers || '1', 10));
    const price = parseFloat(row.raw_unit_price || row.unit_price || '0');
    const sub = qty * price;
    const origDisc = parseFloat(row.orig_line_discount || '0');
    const disc = origDisc * (qty / origQty);
    const net = Math.max(0, sub - disc);
    const rate = parseFloat(row.tax_rate || '0');
    const tax = rate > 0
        ? (row.tax_type === 'fixed' ? rate * qty : (net * rate) / 100)
        : 0;
    const total = net + tax;
    return {
        line_subtotal: sub.toFixed(2),
        discount_amount: disc.toFixed(2),
        tax_amount: tax.toFixed(2),
        line_total: total.toFixed(2),
    };
};

const taxById = computed(() => new Map(props.taxes.map((t) => [t.id, t])));

const computeStandaloneLineTotal = (row) => {
    const qty = Math.max(0, parseInt(row.containers_count || '0', 10));
    const price = parseFloat(row.unit_price || '0');
    const sub = qty * price;
    const tax = row.tax_id ? taxById.value.get(row.tax_id) : null;
    const rate = tax ? parseFloat(tax.rate || '0') : 0;
    const taxAmt = rate > 0 ? (tax.type === 'fixed' ? rate * qty : (sub * rate) / 100) : 0;
    return (sub + taxAmt).toFixed(2);
};

const summary = computed(() => {
    if (form.return_mode === 'invoice_linked') {
        let sub = 0;
        let disc = 0;
        let tax = 0;
        let tot = 0;
        for (const row of linkedRows.value) {
            if (!row.selected) continue;
            const p = computeLinkedLinePreview(row);
            sub += parseFloat(p.line_subtotal);
            disc += parseFloat(p.discount_amount);
            tax += parseFloat(p.tax_amount);
            tot += parseFloat(p.line_total);
        }
        const invRem = parseFloat(invoiceMeta.value?.remaining_amount || '0');
        const credit = Math.min(tot, invRem);
        const refund = Math.max(0, tot - credit);
        return {
            subtotal: sub.toFixed(2),
            discount_amount: disc.toFixed(2),
            tax_amount: tax.toFixed(2),
            total_amount: tot.toFixed(2),
            estimated_credit: credit.toFixed(2),
            estimated_refundable: refund.toFixed(2),
        };
    }

    let sub = 0;
    for (const row of standaloneRows.value) {
        sub += Math.max(0, parseInt(row.containers_count || '0', 10)) * parseFloat(row.unit_price || '0');
    }
    const dVal = parseFloat(form.discount_value || '0');
    let disc = 0;
    if (form.discount_type === 'percentage') {
        disc = Math.min(sub, (sub * dVal) / 100);
    } else if (form.discount_type === 'fixed') {
        disc = Math.min(sub, dVal);
    }

    let tax = 0;
    for (const row of standaloneRows.value) {
        const qty = Math.max(0, parseInt(row.containers_count || '0', 10));
        const lSub = qty * parseFloat(row.unit_price || '0');
        const lDisc = sub > 0 ? disc * (lSub / sub) : 0;
        const lNet = Math.max(0, lSub - lDisc);
        const t = row.tax_id ? taxById.value.get(row.tax_id) : null;
        const rate = t ? parseFloat(t.rate || '0') : 0;
        if (rate > 0) {
            tax += t.type === 'fixed' ? rate * qty : (lNet * rate) / 100;
        }
    }
    const tot = Math.max(0, sub - disc) + tax;
    return {
        subtotal: sub.toFixed(2),
        discount_amount: disc.toFixed(2),
        tax_amount: tax.toFixed(2),
        total_amount: tot.toFixed(2),
        estimated_credit: '0.00',
        estimated_refundable: tot.toFixed(2),
    };
});

const submit = (saveAndPost) => {
    form.save_and_post = saveAndPost;
    if (form.return_mode === 'invoice_linked') {
        form.items = linkedRows.value
            .filter((r) => r.selected && parseInt(r.return_qty || '0', 10) > 0)
            .map((r) => ({
                purchase_invoice_item_id: r.purchase_invoice_item_id,
                containers_count: parseInt(r.return_qty, 10),
            }));
    } else {
        form.items = standaloneRows.value.map((r) => ({
            product_id: r.product_id,
            inventory_batch_id: r.inventory_batch_id,
            containers_count: parseInt(r.containers_count || '0', 10),
            unit_price: parseFloat(r.unit_price || '0'),
            tax_id: r.tax_id || null,
        }));
    }

    if (isEdit.value) {
        form.put(`/portal/purchase-returns/${props.invoiceReturn.id}`);
    } else {
        form.post('/portal/purchase-returns');
    }
};
</script>
