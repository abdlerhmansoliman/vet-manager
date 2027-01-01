<template>
    <ClinicLayout :title="$t('New Purchase Return')">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('New Purchase Return') }}
                    </h1>
                    <p class="text-xs text-stone-500 mt-0.5">
                        {{ $t('Return sealed inventory containers to a supplier.') }}
                    </p>
                </div>
                <Link href="/portal/purchase-returns" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    {{ $t('Back to Purchase Returns') }}
                </Link>
            </div>

            <PurchaseReturnForm
                :initial-invoice-data="initialInvoiceData"
                :selected-purchase-invoice-id="selectedPurchaseInvoiceId"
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
    selectedPurchaseInvoiceId: { type: String, default: '' },
    initialInvoiceData: { type: Object, default: null },
    suppliers: { type: Array, default: () => [] },
    returnableInvoices: { type: Array, default: () => [] },
    returnableBatches: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});
</script>
