<template>
    <ClinicLayout :title="invoiceReturn.return_number">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 font-mono tracking-tight">
                            {{ invoiceReturn.return_number }}
                        </h1>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoiceReturn.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                        >
                            {{ invoiceReturn.status === 'posted' ? $t('Posted') : $t('Draft') }}
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-50 text-sky-700">
                            {{ invoiceReturn.return_mode === 'invoice_linked' ? $t('Invoice-Linked') : $t('Standalone') }}
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                            :class="invoiceReturn.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : invoiceReturn.payment_status === 'partial' ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-600'"
                        >
                            {{ invoiceReturn.payment_status === 'paid' ? $t('Settled') : invoiceReturn.payment_status === 'partial' ? $t('Partial') : $t('Unpaid') }}
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1">
                        {{ $t('Supplier') }}: <strong class="text-stone-800">{{ invoiceReturn.supplier_name }}</strong>
                        <span v-if="invoiceReturn.purchase_invoice_id" class="ms-3">
                            {{ $t('Original Invoice') }}:
                            <Link :href="`/portal/purchases/${invoiceReturn.purchase_invoice_id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                                {{ invoiceReturn.purchase_invoice_number }}
                            </Link>
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/portal/purchase-returns" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50">
                        {{ $t('Back to Purchase Returns') }}
                    </Link>

                    <template v-if="canManageBilling && invoiceReturn.status === 'draft'">
                        <Link
                            :href="`/portal/purchase-returns/${invoiceReturn.id}/edit`"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-800 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Edit') }}
                        </Link>
                        <button
                            type="button"
                            @click="postReturn"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                        >
                            {{ $t('Post & Deduct Stock') }}
                        </button>
                        <button
                            type="button"
                            @click="deleteReturn"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100"
                        >
                            {{ $t('Delete') }}
                        </button>
                    </template>

                    <button
                        v-if="canManageBilling && invoiceReturn.status === 'posted' && Number(invoiceReturn.remaining_amount) > 0"
                        type="button"
                        @click="openPaymentModal"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs"
                    >
                        + {{ $t('Record Refund') }}
                    </button>
                </div>
            </div>

            <!-- Items Table -->
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-stone-100 flex items-center justify-between">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Returned Items') }} ({{ invoiceReturn.items?.length || 0 }})
                    </h2>
                    <span class="text-xs text-stone-500 font-mono">{{ invoiceReturn.return_date }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-100 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Medication') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Batch #') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Expiration') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Returned Qty') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Unit Price') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Tax') }}</th>
                                <th class="px-4 py-3 text-end">{{ $t('Line Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="item in invoiceReturn.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <span class="font-bold text-stone-900 block">{{ item.product_name }}</span>
                                    <span class="text-[11px] font-mono text-stone-400">{{ item.product_sku }}</span>
                                </td>
                                <td class="px-4 py-3 font-mono text-stone-800">{{ item.batch_number || '—' }}</td>
                                <td class="px-4 py-3 font-mono text-stone-600">{{ item.expiration_date || '—' }}</td>
                                <td class="px-4 py-3 font-mono font-bold">{{ item.containers_count }}</td>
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

            <!-- Summary & Refund History -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-3">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Refund Payments History') }}
                    </h2>
                    <div v-if="!invoiceReturn.payments || invoiceReturn.payments.length === 0" class="py-6 text-center text-xs text-stone-400">
                        {{ $t('No refund payments recorded yet.') }}
                    </div>
                    <div v-else class="divide-y divide-stone-100 text-xs">
                        <div v-for="p in invoiceReturn.payments" :key="p.id" class="py-2.5 flex items-center justify-between">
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

                <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs space-y-2.5 text-xs">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Return Summary') }}
                    </h2>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Subtotal') }}</span>
                        <span class="font-mono font-bold text-stone-900">{{ invoiceReturn.subtotal }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Discount') }}</span>
                        <span class="font-mono font-bold text-rose-600">- {{ invoiceReturn.discount_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>{{ $t('Tax') }}</span>
                        <span class="font-mono font-bold text-stone-900">+ {{ invoiceReturn.tax_amount }} {{ currency }}</span>
                    </div>
                    <div class="pt-2 border-t border-stone-200 flex justify-between text-sm font-extrabold text-stone-900">
                        <span>{{ $t('Total Return') }}</span>
                        <span class="font-mono">{{ invoiceReturn.total_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-sky-700 font-bold">
                        <span>{{ $t('Credit Applied to Invoice') }}</span>
                        <span class="font-mono">{{ invoiceReturn.credit_applied_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-stone-800 font-bold">
                        <span>{{ $t('Refundable Amount') }}</span>
                        <span class="font-mono">{{ invoiceReturn.refundable_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700 font-bold">
                        <span>{{ $t('Refunded Amount') }}</span>
                        <span class="font-mono">{{ invoiceReturn.paid_amount }} {{ currency }}</span>
                    </div>
                    <div class="flex justify-between text-rose-600 font-extrabold">
                        <span>{{ $t('Remaining Refund') }}</span>
                        <span class="font-mono">{{ invoiceReturn.remaining_amount }} {{ currency }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Record Refund Modal -->
        <div
            v-if="isPaymentModalOpen"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isPaymentModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Record Refund') }}</h3>
                <form @submit.prevent="submitPayment" class="space-y-4">
                    <div>
                        <label for="refund_amount" class="block text-xs font-bold text-stone-700">{{ $t('Amount') }} ({{ currency }}) *</label>
                        <input
                            id="refund_amount"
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
                            <label for="refund_date" class="block text-xs font-bold text-stone-700">{{ $t('Date') }} *</label>
                            <input id="refund_date" v-model="payForm.payment_date" type="date" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        </div>
                        <div>
                            <label for="refund_method" class="block text-xs font-bold text-stone-700">{{ $t('Payment Method') }}</label>
                            <select id="refund_method" v-model="payForm.payment_method" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs">
                                <option value="cash">{{ $t('Cash') }}</option>
                                <option value="bank_transfer">{{ $t('Bank Transfer') }}</option>
                                <option value="card">{{ $t('Card') }}</option>
                                <option value="check">{{ $t('Check') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="refund_ref" class="block text-xs font-bold text-stone-700">{{ $t('Reference Number') }}</label>
                        <input id="refund_ref" v-model="payForm.reference_number" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isPaymentModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="payForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ payForm.processing ? $t('Saving...') : $t('Save Refund') }}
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
    invoiceReturn: { type: Object, required: true },
    currency: { type: String, default: 'USD' },
    canManageBilling: { type: Boolean, default: false },
});

const isPaymentModalOpen = ref(false);

const payForm = useForm({
    amount: props.invoiceReturn.remaining_amount || '0.00',
    payment_date: new Date().toISOString().slice(0, 10),
    payment_method: 'cash',
    reference_number: '',
    notes: '',
});

const openPaymentModal = () => {
    payForm.clearErrors();
    payForm.amount = props.invoiceReturn.remaining_amount || '0.00';
    isPaymentModalOpen.value = true;
};

const submitPayment = () => {
    payForm.post(`/portal/purchase-returns/${props.invoiceReturn.id}/payments`, {
        preserveScroll: true,
        onSuccess: () => {
            isPaymentModalOpen.value = false;
        },
    });
};

const postReturn = () => {
    router.post(`/portal/purchase-returns/${props.invoiceReturn.id}/post`);
};

const deleteReturn = () => {
    router.delete(`/portal/purchase-returns/${props.invoiceReturn.id}`);
};
</script>
