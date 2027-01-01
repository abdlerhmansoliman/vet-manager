<template>
    <ClinicLayout :title="`${$t('Edit')} ${invoiceReturn.return_number}`">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 font-mono tracking-tight">
                        {{ $t('Edit') }} {{ invoiceReturn.return_number }}
                    </h1>
                </div>
                <Link :href="`/portal/purchase-returns/${invoiceReturn.id}`" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    {{ $t('Back to Return') }}
                </Link>
            </div>

            <PurchaseReturnForm
                :invoice-return="invoiceReturn"
                :initial-invoice-data="initialInvoiceData"
                :suppliers="suppliers"
                :returnable-invoices="returnableInvoices"
                :returnable-batches="returnableBatches"
                :taxes="taxes"
                :discounts="discounts"
                :currency="currency"
            />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import PurchaseReturnForm from '@/Components/PurchaseReturnForm.vue';

defineProps({
    invoiceReturn: { type: Object, required: true },
    initialInvoiceData: { type: Object, default: null },
    suppliers: { type: Array, default: () => [] },
    returnableInvoices: { type: Array, default: () => [] },
    returnableBatches: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});
</script>
