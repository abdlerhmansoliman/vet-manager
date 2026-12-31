<template>
    <form @submit.prevent="submit(false)" class="space-y-6">
        <!-- Client, Case & Invoice Date -->
        <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">{{ $t('Invoice Details') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Client') }} *</label>
                    <SearchableSelect
                        v-model="form.client_id"
                        :options="clientOptions"
                        :placeholder="$t('Search or select client...')"
                    />
                    <p v-if="form.errors.client_id" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.client_id }}</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Clinical Case (Optional)') }}</label>
                    <SearchableSelect
                        v-model="form.case_id"
                        :options="caseOptions"
                        :placeholder="$t('Search by case # or patient...')"
                        @update:modelValue="onCaseSelected"
                    />
                </div>
                <div>
                    <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Invoice Date') }} *</label>
                    <input v-model="form.invoice_date" type="date" required class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs" />
                    <p v-if="form.errors.invoice_date" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.invoice_date }}</p>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-stone-700 mb-1.5">{{ $t('Notes') }}</label>
                <input v-model="form.notes" type="text" :placeholder="$t('Optional invoice notes...')" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs" />
            </div>
        </div>

        <!-- Quick-Add Bars: Services & Take-Home Pharmacy Products -->
        <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">{{ $t('Add Services or Pharmacy Items') }}</h2>
                    <p class="text-[11px] text-stone-500">
                        {{ $t('Administered doses & completed tasks load automatically from the case. Add extra services or take-home pharmacy boxes below.') }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Add Clinical Service') }}</label>
                    <SearchableSelect
                        v-model="quickServiceId"
                        :options="serviceOptions"
                        :placeholder="$t('Search service to add...')"
                        @update:modelValue="addServiceFromSearch"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-stone-600 mb-1">{{ $t('Add Take-Home Medication (Full Container)') }}</label>
                    <SearchableSelect
                        v-model="quickProductId"
                        :options="productOptions"
                        :placeholder="$t('Search medication or SKU...')"
                        @update:modelValue="addProductFromSearch"
                    />
                </div>
            </div>

            <p v-if="form.errors.items" class="text-xs text-rose-600 font-semibold">{{ form.errors.items }}</p>

            <!-- Items Table -->
            <div v-if="form.items.length === 0" class="text-center py-8 text-xs text-stone-400 border border-dashed border-stone-200 rounded-xl">
                {{ $t('No items yet. Select a clinical case above or add services / medications.') }}
            </div>

            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 text-xs">
                    <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                        <tr>
                            <th class="px-3 py-2.5 text-start">{{ $t('Type') }}</th>
                            <th class="px-3 py-2.5 text-start">{{ $t('Description') }}</th>
                            <th class="px-3 py-2.5 text-start w-28">{{ $t('Quantity') }}</th>
                            <th class="px-3 py-2.5 text-start w-28">{{ $t('Unit Price') }}</th>
                            <th class="px-3 py-2.5 text-start min-w-[180px]">{{ $t('Tax') }}</th>
                            <th class="px-3 py-2.5 text-end">{{ $t('Total') }}</th>
                            <th class="px-3 py-2.5 text-end"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="(item, idx) in form.items" :key="`${item.billable_id || 'manual'}-${idx}`">
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold" :class="itemTypeBadgeClass(item.item_type)">
                                    {{ itemTypeLabel(item.item_type) }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-semibold text-stone-900">
                                <input v-model="item.description" type="text" required class="w-full min-w-[180px] rounded-lg border border-stone-200 px-2.5 py-1.5 text-xs" />
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-1">
                                    <input
                                        :value="item.quantity"
                                        @input="item.quantity = sanitizeNumericValue($event.target.value, { allowDecimal: item.item_type !== 'pharmacy_product' })"
                                        @keydown="blockInvalidNumericKey($event, { allowDecimal: item.item_type !== 'pharmacy_product' })"
                                        type="text"
                                        :inputmode="item.item_type === 'pharmacy_product' ? 'numeric' : 'decimal'"
                                        required
                                        class="w-20 rounded-lg border border-stone-300 px-2 py-1.5 text-xs font-mono"
                                    />
                                    <span class="text-[11px] text-stone-500">{{ item.unit_label || '' }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-2.5">
                                <input
                                    :value="item.unit_price"
                                    @input="item.unit_price = sanitizeNumericValue($event.target.value)"
                                    @keydown="blockInvalidNumericKey($event)"
                                    type="text"
                                    inputmode="decimal"
                                    required
                                    class="w-24 rounded-lg border border-stone-300 px-2 py-1.5 text-xs font-mono"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <select v-model="item.tax_id" class="w-full rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 text-xs">
                                    <option value="">{{ $t('No Tax (0%)') }}</option>
                                    <option v-for="t in taxes" :key="t.id" :value="t.id">
                                        {{ t.name }} ({{ t.type === 'fixed' ? `${t.rate} ${currency}` : `${t.rate}%` }})
                                    </option>
                                </select>
                            </td>
                            <td class="px-3 py-2.5 text-end font-mono font-bold text-stone-900 whitespace-nowrap">
                                {{ lineComputed(idx).lineTotal.toFixed(2) }} {{ currency }}
                            </td>
                            <td class="px-3 py-2.5 text-end">
                                <button type="button" @click="removeItem(idx)" class="text-rose-600 hover:underline font-bold">
                                    {{ $t('Remove') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Discount, Payment & Totals -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-4">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">{{ $t('Discount & Payment') }}</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Saved Discount Rule') }}</label>
                        <select v-model="form.discount_id" @change="applySavedDiscount" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="">{{ $t('None / Manual') }}</option>
                            <option v-for="d in discounts" :key="d.id" :value="d.id">
                                {{ d.name }} ({{ d.type === 'percentage' ? `${d.value}%` : `${d.value} ${currency}` }})
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Discount Type') }}</label>
                            <select v-model="form.discount_type" :disabled="Boolean(form.discount_id)" class="w-full rounded-xl border border-stone-300 bg-white px-2.5 py-2 text-xs">
                                <option value="">{{ $t('None') }}</option>
                                <option value="percentage">%</option>
                                <option value="fixed">{{ currency }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Value') }}</label>
                            <input
                                :value="form.discount_value"
                                @input="form.discount_value = sanitizeNumericValue($event.target.value)"
                                @keydown="blockInvalidNumericKey($event)"
                                :disabled="Boolean(form.discount_id) || !form.discount_type"
                                type="text"
                                inputmode="decimal"
                                class="w-full rounded-xl border border-stone-300 px-2.5 py-2 text-xs font-mono"
                            />
                        </div>
                    </div>
                </div>

                <!-- Payment Status (Default: Paid in Full) -->
                <div class="pt-3 border-t border-stone-100 space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Payment Status') }}</label>
                        <select v-model="form.payment_mode" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="paid">{{ $t('Paid in Full') }}</option>
                            <option value="partial">{{ $t('Partial Payment') }}</option>
                            <option value="unpaid">{{ $t('Deferred (Unpaid)') }}</option>
                        </select>
                    </div>

                    <div v-if="form.payment_mode !== 'paid'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Due Date') }}</label>
                            <input v-model="form.due_date" type="date" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs" />
                        </div>
                        <div v-if="form.payment_mode === 'partial'">
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Initial Payment Amount') }} *</label>
                            <input
                                :value="form.initial_payment_amount"
                                @input="form.initial_payment_amount = sanitizeNumericValue($event.target.value)"
                                @keydown="blockInvalidNumericKey($event)"
                                type="text"
                                inputmode="decimal"
                                class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono"
                            />
                        </div>
                    </div>

                    <div v-if="form.payment_mode !== 'unpaid'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Payment Method') }}</label>
                            <select v-model="form.initial_payment_method" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Reference #') }}</label>
                            <input v-model="form.initial_payment_reference" type="text" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Totals & Actions -->
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs flex flex-col justify-between space-y-4">
                <div class="space-y-2.5 text-xs">
                    <h2 class="font-extrabold uppercase tracking-wider text-stone-700 pb-2 border-b border-stone-100">{{ $t('Invoice Summary') }}</h2>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Subtotal') }}</span><span class="font-mono font-semibold">{{ summary.subtotal.toFixed(2) }} {{ currency }}</span></div>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Discount') }}</span><span class="font-mono text-rose-600">- {{ summary.discount.toFixed(2) }} {{ currency }}</span></div>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Tax') }}</span><span class="font-mono text-emerald-700">+ {{ summary.tax.toFixed(2) }} {{ currency }}</span></div>
                    <div class="flex justify-between text-base font-extrabold pt-2 border-t border-stone-200">
                        <span>{{ $t('Grand Total') }}</span>
                        <span class="font-mono text-emerald-700">{{ summary.total.toFixed(2) }} {{ currency }}</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2.5 pt-4 border-t border-stone-100">
                    <Link href="/portal/sales" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200">
                        {{ $t('Cancel') }}
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-stone-800 bg-stone-200 hover:bg-stone-300"
                    >
                        {{ $t('Save as Draft') }}
                    </button>
                    <button
                        type="button"
                        :disabled="form.processing"
                        @click="submit(true)"
                        class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                    >
                        {{ $t('Save & Post Invoice') }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    invoice: { type: Object, default: null },
    clients: { type: Array, default: () => [] },
    cases: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    selectedClientId: { type: String, default: '' },
    selectedPatientId: { type: String, default: '' },
    selectedCaseId: { type: String, default: '' },
    selectedReproductiveCaseId: { type: String, default: '' },
    initialItems: { type: Array, default: () => [] },
});

const mapInitialItem = (it) => ({
    item_type: it.item_type || 'service',
    billable_type: it.billable_type || null,
    billable_id: it.billable_id || null,
    billable_ids: Array.isArray(it.billable_ids) ? it.billable_ids : (it.billable_id ? [it.billable_id] : []),
    product_id: it.product_id || null,
    clinic_service_id: it.clinic_service_id || null,
    description: it.description || '',
    quantity: String(it.quantity ?? '1'),
    unit_label: it.unit_label || '',
    unit_price: String(it.unit_price ?? '0.00'),
    tax_id: it.tax_id || '',
});

const existingItems = (props.invoice?.items || []).map(mapInitialItem);
const appendedItems = (props.initialItems || []).filter((it) => {
    if (!it.billable_id) return true;
    return !existingItems.some((ex) => ex.billable_id === it.billable_id && ex.billable_type === it.billable_type);
}).map(mapInitialItem);

const form = useForm({
    sale_type: props.invoice?.sale_type || 'clinical',
    client_id: props.invoice?.client_id || props.selectedClientId || '',
    patient_id: props.invoice?.patient_id || props.selectedPatientId || '',
    case_id: props.invoice?.case_id || props.selectedCaseId || '',
    reproductive_case_id: props.invoice?.reproductive_case_id || props.selectedReproductiveCaseId || '',
    invoice_date: props.invoice?.invoice_date || new Date().toISOString().slice(0, 10),
    due_date: props.invoice?.due_date || '',
    discount_id: props.invoice?.discount_id || '',
    discount_type: props.invoice?.discount_type || '',
    discount_value: props.invoice?.discount_value || '0.00',
    payment_mode: 'paid',
    initial_payment_amount: '',
    initial_payment_method: 'cash',
    initial_payment_reference: '',
    notes: props.invoice?.notes || '',
    save_and_post: false,
    items: [...existingItems, ...appendedItems],
});

const clientOptions = computed(() => props.clients.map((c) => ({
    value: c.id,
    label: c.phone ? `${c.name} (${c.phone})` : c.name,
})));

const caseOptions = computed(() => {
    const filtered = form.client_id
        ? props.cases.filter((c) => c.client_id === form.client_id)
        : props.cases;
    return filtered.map((c) => ({
        value: c.id,
        label: `${c.case_number} — ${c.patient_name || ''}${c.chief_complaint ? ` (${c.chief_complaint})` : ''}`,
    }));
});

const serviceOptions = computed(() => props.services.map((s) => ({
    value: s.id,
    label: `${s.name} — ${s.default_price} ${props.currency}`,
})));

const productOptions = computed(() => props.products.map((p) => ({
    value: p.id,
    label: `${p.name}${p.sku ? ` (${p.sku})` : ''} — ${p.selling_price} ${props.currency}${p.available_containers !== undefined ? ` • ${trans('Stock')}: ${p.available_containers}` : ''}`,
})));

const quickServiceId = ref('');
const quickProductId = ref('');

const onCaseSelected = async (caseId) => {
    if (!caseId) {
        return;
    }
    try {
        const res = await fetch(`/portal/sales/unbilled-items?case_id=${encodeURIComponent(caseId)}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const data = await res.json();
        if (data.client_id) form.client_id = data.client_id;
        if (data.patient_id) form.patient_id = data.patient_id;
        const newItems = (data.items || []).filter((it) => {
            if (!it.billable_id) return true;
            return !form.items.some((ex) => ex.billable_id === it.billable_id && ex.billable_type === it.billable_type);
        }).map(mapInitialItem);
        form.items.push(...newItems);
    } catch {
        // Ignore transient network errors
    }
};

const addServiceFromSearch = (serviceId) => {
    if (!serviceId) return;
    const srv = props.services.find((s) => s.id === serviceId);
    if (!srv) return;
    form.items.push({
        item_type: 'service',
        billable_type: null,
        billable_id: null,
        product_id: null,
        clinic_service_id: srv.id,
        description: srv.name,
        quantity: '1',
        unit_label: trans('service'),
        unit_price: srv.default_price || '0.00',
        tax_id: srv.tax_id || '',
    });
    quickServiceId.value = '';
};

const addProductFromSearch = (productId) => {
    if (!productId) return;
    const prod = props.products.find((p) => p.id === productId);
    if (!prod) return;

    const existing = form.items.find((it) => it.item_type === 'pharmacy_product' && it.product_id === prod.id);
    if (existing) {
        existing.quantity = String((parseInt(existing.quantity || '1', 10) || 1) + 1);
    } else {
        form.items.push({
            item_type: 'pharmacy_product',
            billable_type: null,
            billable_id: null,
            product_id: prod.id,
            clinic_service_id: null,
            description: prod.name,
            quantity: '1',
            unit_label: trans('box'),
            unit_price: prod.selling_price || '0.00',
            tax_id: prod.tax_id || '',
        });
    }
    quickProductId.value = '';
};

const removeItem = (idx) => {
    form.items.splice(idx, 1);
};

const applySavedDiscount = () => {
    if (!form.discount_id) return;
    const d = props.discounts.find((x) => x.id === form.discount_id);
    if (d) {
        form.discount_type = d.type;
        form.discount_value = d.value;
    }
};

const summary = computed(() => {
    let subtotal = 0;
    const subs = form.items.map((it) => {
        const s = (parseFloat(it.quantity) || 0) * (parseFloat(it.unit_price) || 0);
        subtotal += s;
        return s;
    });

    let discount = 0;
    const dVal = parseFloat(form.discount_value) || 0;
    if (form.discount_type === 'percentage') discount = (subtotal * dVal) / 100;
    else if (form.discount_type === 'fixed') discount = dVal;
    if (discount > subtotal) discount = subtotal;

    let tax = 0;
    form.items.forEach((it, idx) => {
        const sub = subs[idx];
        const share = subtotal > 0 ? (discount * (sub / subtotal)) : 0;
        const net = Math.max(0, sub - share);
        const taxObj = props.taxes.find((t) => t.id === it.tax_id);
        if (taxObj) {
            const rate = parseFloat(taxObj.rate) || 0;
            const qty = parseFloat(it.quantity) || 0;
            tax += taxObj.type === 'fixed' ? rate * qty : (net * rate) / 100;
        }
    });

    return { subtotal, discount, tax, total: Math.max(0, subtotal - discount + tax) };
});

const lineComputed = (idx) => {
    const it = form.items[idx];
    const sub = (parseFloat(it.quantity) || 0) * (parseFloat(it.unit_price) || 0);
    const share = summary.value.subtotal > 0 ? (summary.value.discount * (sub / summary.value.subtotal)) : 0;
    const net = Math.max(0, sub - share);
    const taxObj = props.taxes.find((t) => t.id === it.tax_id);
    const rate = taxObj ? (parseFloat(taxObj.rate) || 0) : 0;
    const qty = parseFloat(it.quantity) || 0;
    const taxAmt = taxObj ? (taxObj.type === 'fixed' ? rate * qty : (net * rate) / 100) : 0;
    return { lineTotal: net + taxAmt };
};

const submit = (andPost) => {
    form.save_and_post = andPost;
    if (props.invoice) {
        form.put(`/portal/sales/${props.invoice.id}`);
    } else {
        form.post('/portal/sales');
    }
};

const itemTypeLabel = (type) => {
    if (type === 'administered_dose') return trans('Dose');
    if (type === 'pharmacy_product') return trans('Pharmacy');
    return trans('Service');
};

const itemTypeBadgeClass = (type) => {
    if (type === 'administered_dose') return 'bg-sky-50 text-sky-800 border border-sky-200';
    if (type === 'pharmacy_product') return 'bg-emerald-50 text-emerald-800 border border-emerald-200';
    return 'bg-purple-50 text-purple-800 border border-purple-200';
};
</script>
