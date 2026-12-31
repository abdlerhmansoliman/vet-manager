<template>
    <ClinicLayout :title="invoice.invoice_number">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 font-mono tracking-tight">
                            {{ invoice.invoice_number }}
                        </h1>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoice.sale_type === 'pharmacy' ? 'bg-teal-50 text-teal-800 border border-teal-200' : 'bg-sky-50 text-sky-800 border border-sky-200'"
                        >
                            {{ invoice.sale_type === 'pharmacy' ? $t('Pharmacy Sale') : $t('Clinical Invoice') }}
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoice.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                        >
                            {{ invoice.status === 'posted' ? $t('Posted') : $t('Draft') }}
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoice.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : invoice.payment_status === 'partial' ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-600'"
                        >
                            {{ invoice.payment_status === 'paid' ? $t('Paid') : invoice.payment_status === 'partial' ? $t('Partial') : $t('Unpaid') }}
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1">
                        {{ $t('Customer') }}: <strong class="text-stone-800">{{ invoice.display_customer_name || invoice.client_name || $t('Walk-in Customer') }}</strong>
                        <span v-if="invoice.customer_phone && !invoice.client_id" class="ms-2 font-mono text-stone-500">
                            ({{ invoice.customer_phone }})
                        </span>
                        <span v-if="invoice.patient_name" class="ms-3">
                            {{ $t('Patient') }}: <strong class="text-stone-800">{{ invoice.patient_name }}</strong>
                        </span>
                        <Link
                            v-if="invoice.case_id"
                            :href="`/portal/cases/${invoice.case_id}`"
                            class="ms-3 font-mono font-bold text-emerald-700 hover:underline"
                        >
                            {{ invoice.case_number }}
                        </Link>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/portal/sales" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50">
                        {{ $t('Back to Sales') }}
                    </Link>

                    <template v-if="canManageBilling && invoice.status === 'draft'">
                        <Link
                            :href="`/portal/sales/${invoice.id}/edit`"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Edit') }}
                        </Link>
                        <button
                            type="button"
                            @click="openPostModal"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                        >
                            {{ $t('Post Invoice') }}
                        </button>
                        <button
                            type="button"
                            @click="deleteInvoice"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100"
                        >
                            {{ $t('Delete') }}
                        </button>
                    </template>

                    <button
                        v-if="canManageBilling && invoice.status === 'posted' && Number(invoice.remaining_amount) > 0"
                        type="button"
                        @click="openPaymentModal"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                    >
                        + {{ $t('Record Payment') }}
                    </button>
                </div>
            </div>

            <!-- Alert if new unbilled items were added to the case after this draft was created -->
            <div
                v-if="invoice.status === 'draft' && newUnbilledCount > 0"
                class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div class="text-xs text-amber-900 font-semibold">
                    {{ $t(':count new unbilled item(s) were added to this case after this draft was created.', { count: newUnbilledCount }) }}
                </div>
                <Link
                    v-if="canManageBilling"
                    :href="`/portal/sales/${invoice.id}/edit?append_unbilled=1`"
                    class="self-start sm:self-auto px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 transition"
                >
                    {{ $t('Append New Items to Draft') }}
                </Link>
            </div>

            <!-- Items Table -->
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-stone-100 flex items-center justify-between">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Invoice Items') }} ({{ invoice.items?.length || 0 }})
                    </h2>
                    <span class="text-xs text-stone-500 font-mono">{{ invoice.invoice_date }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-100 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Type') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Description') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Quantity') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Unit Price') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Tax') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Line Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="item in invoice.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <span
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold"
                                        :class="itemTypeBadgeClass(item.item_type)"
                                    >
                                        {{ itemTypeLabel(item.item_type) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-bold text-stone-900">
                                    {{ item.description }}
                                    <span v-if="item.deducts_inventory" class="ms-1.5 text-[10px] font-semibold text-emerald-700">
                                        ({{ $t('Deducts Stock') }})
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-700">
                                    {{ item.quantity }} {{ item.unit_label || '' }}
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-700">{{ item.unit_price }} {{ currency }}</td>
                                <td class="px-4 py-3 text-stone-600">
                                    <span v-if="item.tax_name">
                                        {{ item.tax_name }} ({{ item.tax_type === 'fixed' ? `${item.tax_rate} ${currency}` : `${item.tax_rate}%` }})
                                        — <span class="font-mono">{{ item.tax_amount }}</span>
                                    </span>
                                    <span v-else class="text-stone-400">0%</span>
                                </td>
                                <td class="px-4 py-3 text-end font-mono font-bold text-stone-900">{{ item.line_total }} {{ currency }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Summary & Payments -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-2.5 text-xs">
                    <h2 class="font-extrabold text-stone-800 uppercase tracking-wider pb-2 border-b border-stone-100">{{ $t('Summary') }}</h2>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Subtotal') }}</span><span class="font-mono font-semibold">{{ invoice.subtotal }} {{ currency }}</span></div>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Discount') }}</span><span class="font-mono text-rose-600">- {{ invoice.discount_amount }} {{ currency }}</span></div>
                    <div class="flex justify-between"><span class="text-stone-500">{{ $t('Tax') }}</span><span class="font-mono text-emerald-700">+ {{ invoice.tax_amount }} {{ currency }}</span></div>
                    <div class="flex justify-between text-sm font-extrabold pt-2 border-t border-stone-200">
                        <span>{{ $t('Grand Total') }}</span>
                        <span class="font-mono">{{ invoice.total_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700 font-bold">
                        <span>{{ $t('Paid Amount') }}</span>
                        <span class="font-mono">{{ invoice.paid_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-rose-600 font-bold">
                        <span>{{ $t('Remaining Balance') }}</span>
                        <span class="font-mono">{{ invoice.remaining_amount }} {{ currency }}</span>
                    </div>
                    <div v-if="invoice.due_date" class="pt-2 text-stone-500">{{ $t('Due Date') }}: <span class="font-mono">{{ invoice.due_date }}</span></div>
                    <div v-if="invoice.notes" class="pt-2 text-stone-600 italic">{{ invoice.notes }}</div>
                </div>

                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-3">
                    <h2 class="text-xs font-extrabold text-stone-800 uppercase tracking-wider">{{ $t('Payments History') }}</h2>
                    <div v-if="!invoice.payments?.length" class="text-xs text-stone-400 py-6 text-center">
                        {{ $t('No payments recorded yet.') }}
                    </div>
                    <div v-else class="divide-y divide-stone-100 text-xs">
                        <div v-for="pay in invoice.payments" :key="pay.id" class="py-2.5 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-stone-900 font-mono">{{ pay.amount }} {{ currency }}</div>
                                <div class="text-[11px] text-stone-500">
                                    {{ pay.payment_date }} &bull; {{ $t(pay.payment_method) }}
                                    <span v-if="pay.reference_number" class="ms-1 font-mono">({{ pay.reference_number }})</span>
                                </div>
                            </div>
                            <span class="text-[11px] text-stone-400">{{ pay.recorded_by_name }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Post Draft Modal -->
        <div
            v-if="isPostModalOpen"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isPostModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Post Sales Invoice') }}</h3>
                <p class="text-xs text-stone-500">
                    {{ $t('Posting locks this invoice permanently and deducts stock for take-home pharmacy items.') }}
                </p>
                <form @submit.prevent="submitPost" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Payment Status') }}</label>
                        <select v-model="postForm.payment_mode" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                            <option value="paid">{{ $t('Paid in Full') }} ({{ invoice.total_amount }} {{ currency }})</option>
                            <option value="partial" :disabled="!invoice.client_id">{{ $t('Partial Payment') }}</option>
                            <option value="unpaid" :disabled="!invoice.client_id">{{ $t('Deferred (Unpaid)') }}</option>
                        </select>
                        <p v-if="!invoice.client_id" class="text-[11px] text-stone-500 mt-1">
                            {{ $t('Walk-in sales must be paid in full.') }}
                        </p>
                    </div>
                    <div v-if="postForm.payment_mode === 'partial'">
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Initial Payment Amount') }} *</label>
                        <input
                            :value="postForm.initial_payment_amount"
                            @input="postForm.initial_payment_amount = sanitizeNumericValue($event.target.value)"
                            @keydown="blockInvalidNumericKey($event)"
                            type="text"
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono"
                        />
                    </div>
                    <div v-if="postForm.payment_mode !== 'unpaid'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-stone-700">{{ $t('Method') }}</label>
                            <select v-model="postForm.initial_payment_method" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-stone-700">{{ $t('Reference #') }}</label>
                            <input v-model="postForm.initial_payment_reference" type="text" class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isPostModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="postForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ postForm.processing ? $t('Posting...') : $t('Confirm & Post') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Record Payment Modal -->
        <div
            v-if="isPaymentModalOpen"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isPaymentModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Record Payment') }}</h3>
                <form @submit.prevent="submitPayment" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Amount') }} * ({{ $t('Max') }}: {{ invoice.remaining_amount }})</label>
                        <input
                            :value="paymentForm.amount"
                            @input="paymentForm.amount = sanitizeNumericValue($event.target.value)"
                            @keydown="blockInvalidNumericKey($event)"
                            type="text"
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono"
                        />
                        <p v-if="paymentForm.errors.amount" class="text-xs text-rose-600 mt-1">{{ paymentForm.errors.amount }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-stone-700">{{ $t('Date') }} *</label>
                            <input v-model="paymentForm.payment_date" type="date" required class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-stone-700">{{ $t('Method') }} *</label>
                            <select v-model="paymentForm.payment_method" class="mt-1 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-stone-700">{{ $t('Reference #') }}</label>
                        <input v-model="paymentForm.reference_number" type="text" class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs font-mono" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isPaymentModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="paymentForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ paymentForm.processing ? $t('Saving...') : $t('Save Payment') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    invoice: { type: Object, required: true },
    newUnbilledCount: { type: Number, default: 0 },
    currency: { type: String, default: 'USD' },
    canManageBilling: { type: Boolean, default: false },
});

const isPostModalOpen = ref(false);
const postForm = useForm({
    payment_mode: 'paid',
    initial_payment_amount: '',
    initial_payment_method: 'cash',
    initial_payment_reference: '',
});

const openPostModal = () => {
    postForm.payment_mode = 'paid';
    postForm.initial_payment_amount = '';
    postForm.initial_payment_method = 'cash';
    postForm.initial_payment_reference = '';
    isPostModalOpen.value = true;
};

const submitPost = () => {
    postForm.post(`/portal/sales/${props.invoice.id}/post`, {
        onSuccess: () => {
            isPostModalOpen.value = false;
        },
    });
};

const deleteInvoice = () => {
    if (!confirm(trans('Delete this draft invoice?'))) {
        return;
    }
    router.delete(`/portal/sales/${props.invoice.id}`);
};

const isPaymentModalOpen = ref(false);
const paymentForm = useForm({
    amount: '',
    payment_date: new Date().toISOString().slice(0, 10),
    payment_method: 'cash',
    reference_number: '',
    notes: '',
});

const openPaymentModal = () => {
    paymentForm.clearErrors();
    paymentForm.amount = props.invoice.remaining_amount;
    paymentForm.payment_date = new Date().toISOString().slice(0, 10);
    isPaymentModalOpen.value = true;
};

const submitPayment = () => {
    paymentForm.post(`/portal/sales/${props.invoice.id}/payments`, {
        preserveScroll: true,
        onSuccess: () => {
            isPaymentModalOpen.value = false;
        },
    });
};

const itemTypeLabel = (type) => {
    if (type === 'administered_dose') return trans('Administered Dose');
    if (type === 'pharmacy_product') return trans('Pharmacy Dispense');
    return trans('Clinical Service');
};

const itemTypeBadgeClass = (type) => {
    if (type === 'administered_dose') return 'bg-sky-50 text-sky-800 border border-sky-200';
    if (type === 'pharmacy_product') return 'bg-emerald-50 text-emerald-800 border border-emerald-200';
    return 'bg-purple-50 text-purple-800 border border-purple-200';
};
</script>
