<template>
    <ClinicLayout :title="invoice.invoice_number">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 font-mono tracking-tight">
                            {{ invoice.invoice_number }}
                        </h1>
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
                        <span
                            v-if="invoice.return_status === 'partial' || invoice.return_status === 'full'"
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoice.return_status === 'full' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'"
                        >
                            {{ invoice.return_status === 'full' ? $t('Fully Returned') : $t('Partially Returned') }}
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1">
                        {{ $t('Supplier') }}: <strong class="text-stone-800">{{ invoice.supplier_name }}</strong>
                        <span v-if="invoice.supplier_invoice_number" class="ms-3 font-mono">
                            ({{ $t('Ref') }}: {{ invoice.supplier_invoice_number }})
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/portal/purchases" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50">
                        {{ $t('Back to Purchases') }}
                    </Link>

                    <template v-if="canManageBilling && invoice.status === 'draft'">
                        <Link
                            :href="`/portal/purchases/${invoice.id}/edit`"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Edit') }}
                        </Link>
                        <button
                            type="button"
                            @click="postInvoice"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                        >
                            {{ $t('Post & Receive Stock') }}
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
                    <Link
                        v-if="canManageBilling && invoice.status === 'posted' && invoice.return_status !== 'full'"
                        :href="`/portal/purchase-returns/create?purchase_invoice_id=${invoice.id}`"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-amber-800 bg-amber-100 hover:bg-amber-200 transition"
                    >
                        + {{ $t('Create Return') }}
                    </Link>
                </div>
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
                                <th class="px-4 py-3 text-start">{{ $t('Medication') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Batch #') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Expiration') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Quantity') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Container Price') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Tax') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Line Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="item in invoice.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <span class="font-bold text-stone-900 block">{{ item.product_name }}</span>
                                    <span class="text-[11px] font-mono text-stone-400">{{ item.product_sku }}</span>
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-800">{{ item.batch_number || '—' }}</td>
                                <td class="px-4 py-3 font-mono text-stone-600">{{ item.expiration_date || '—' }}</td>
                                <td class="px-4 py-3 font-mono">
                                    <strong>{{ item.containers_count }}</strong> &times; {{ item.base_quantity_per_container }} {{ item.base_unit }}
                                </td>
                                <td class="px-4 py-3 font-mono">{{ item.unit_price }} {{ currency }}</td>
                                <td class="px-4 py-3 font-mono text-stone-600">
                                    <span v-if="Number(item.tax_rate) > 0">{{ item.tax_name }} ({{ item.tax_type === 'fixed' ? `${item.tax_rate} ${currency}` : `${item.tax_rate}%` }})</span>
                                    <span v-else>0%</span>
                                </td>
                                <td class="px-4 py-3 text-end font-mono font-bold text-emerald-700">{{ item.line_total }} {{ currency }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Summary & Payments -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Payments History -->
                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-3">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Payments History') }}
                    </h2>
                    <div v-if="!invoice.payments || invoice.payments.length === 0" class="py-6 text-center text-xs text-stone-400">
                        {{ $t('No payments recorded yet.') }}
                    </div>
                    <div v-else class="divide-y divide-stone-100 text-xs">
                        <div v-for="p in invoice.payments" :key="p.id" class="py-2.5 flex items-center justify-between">
                            <div>
                                <span class="font-bold text-stone-900 font-mono">{{ p.amount }} {{ currency }}</span>
                                <span class="ms-2 px-2 py-0.5 rounded bg-stone-100 text-stone-600 text-[10px] font-bold uppercase">
                                    {{ p.payment_method }}
                                </span>
                                <span v-if="p.reference_number" class="block text-[11px] font-mono text-stone-400 mt-0.5">
                                    {{ $t('Ref') }}: {{ p.reference_number }}
                                </span>
                            </div>
                            <div class="text-end text-stone-500">
                                <span class="font-mono block">{{ p.payment_date }}</span>
                                <span class="text-[11px]">{{ p.recorded_by_name }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Totals Breakdown -->
                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-2.5 text-xs">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Invoice Summary') }}
                    </h2>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Subtotal') }}</span>
                        <span class="font-mono font-bold text-stone-900">{{ invoice.subtotal }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Discount') }}</span>
                        <span class="font-mono font-bold text-rose-600">- {{ invoice.discount_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Tax') }}</span>
                        <span class="font-mono font-bold text-stone-900">+ {{ invoice.tax_amount }} {{ currency }}</span>
                    </div>
                    <div class="pt-2 border-t border-stone-200 flex justify-between text-sm font-extrabold text-stone-900">
                        <span>{{ $t('Total Amount') }}</span>
                        <span class="font-mono">{{ invoice.total_amount }} {{ currency }}</span>
                    </div>
                    <div v-if="Number(invoice.returned_amount) > 0" class="flex justify-between text-amber-700 font-bold">
                        <span>{{ $t('Returned Amount') }}</span>
                        <span class="font-mono">- {{ invoice.returned_amount }} {{ currency }}</span>
                    </div>
                    <div v-if="Number(invoice.returned_amount) > 0" class="flex justify-between text-stone-900 font-extrabold">
                        <span>{{ $t('Net Total') }}</span>
                        <span class="font-mono">{{ invoice.net_total_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700 font-bold">
                        <span>{{ $t('Paid Amount') }}</span>
                        <span class="font-mono">{{ invoice.paid_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-rose-600 font-extrabold">
                        <span>{{ $t('Remaining Balance') }}</span>
                        <span class="font-mono">{{ invoice.remaining_amount }} {{ currency }}</span>
                    </div>
                </div>
            </div>

            <!-- Linked Returns -->
            <div v-if="invoice.returns && invoice.returns.length > 0" class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-3">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                    {{ $t('Linked Purchase Returns') }} ({{ invoice.returns.length }})
                </h2>
                <div class="divide-y divide-stone-100 text-xs">
                    <div v-for="ret in invoice.returns" :key="ret.id" class="py-2.5 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <Link :href="`/portal/purchase-returns/${ret.id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                                {{ ret.return_number }}
                            </Link>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="ret.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                            >
                                {{ ret.status === 'posted' ? $t('Posted') : $t('Draft') }}
                            </span>
                            <span class="text-stone-400 font-mono">{{ ret.return_date }}</span>
                        </div>
                        <div class="font-mono font-bold text-stone-900">
                            {{ ret.total_amount }} {{ currency }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Record Payment Modal -->
        <div
            v-if="isPaymentModalOpen"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isPaymentModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Record Payment') }}</h3>
                <form @submit.prevent="submitPayment" class="space-y-4">
                    <div>
                        <label for="pay_amount" class="block text-xs font-bold text-stone-700">{{ $t('Amount') }} ({{ currency }}) *</label>
                        <input
                            id="pay_amount"
                            :value="payForm.amount"
                            @keydown="blockInvalidNumericKey($event)"
                            @input="payForm.amount = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                            type="text"
                            inputmode="decimal"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono"
                        />
                        <p v-if="payForm.errors.amount" class="text-xs text-rose-600 mt-1 font-semibold">{{ payForm.errors.amount }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="pay_date" class="block text-xs font-bold text-stone-700">{{ $t('Date') }} *</label>
                            <input id="pay_date" v-model="payForm.payment_date" type="date" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        </div>
                        <div>
                            <label for="pay_method" class="block text-xs font-bold text-stone-700">{{ $t('Payment Method') }}</label>
                            <select id="pay_method" v-model="payForm.payment_method" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs">
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="pay_ref" class="block text-xs font-bold text-stone-700">{{ $t('Reference Number') }}</label>
                        <input id="pay_ref" v-model="payForm.reference_number" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isPaymentModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="payForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ payForm.processing ? $t('Saving...') : $t('Save Payment') }}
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
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    invoice: { type: Object, required: true },
    currency: { type: String, default: 'USD' },
    canManageBilling: { type: Boolean, default: false },
});

const isPaymentModalOpen = ref(false);

const payForm = useForm({
    amount: props.invoice.remaining_amount || '0.00',
    payment_date: new Date().toISOString().slice(0, 10),
    payment_method: 'cash',
    reference_number: '',
    notes: '',
});

const openPaymentModal = () => {
    payForm.clearErrors();
    payForm.amount = props.invoice.remaining_amount || '0.00';
    isPaymentModalOpen.value = true;
};

const submitPayment = () => {
    payForm.post(`/portal/purchases/${props.invoice.id}/payments`, {
        preserveScroll: true,
        onSuccess: () => {
            isPaymentModalOpen.value = false;
        },
    });
};

const postInvoice = () => {
    router.post(`/portal/purchases/${props.invoice.id}/post`);
};

const deleteInvoice = () => {
    router.delete(`/portal/purchases/${props.invoice.id}`);
};
</script>
