<template>
    <ClinicLayout :title="$t('Edit Purchase Invoice')">
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Edit Purchase Invoice') }} — <span class="font-mono text-emerald-700">{{ invoice.invoice_number }}</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Modify draft items, prices, batches, or taxes before posting to inventory.') }}
                    </p>
                </div>

                <Link :href="`/portal/purchases/${invoice.id}`" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Invoice') }}
                </Link>
            </div>

            <PurchaseInvoiceForm
                :invoice="invoice"
                :suppliers="suppliers"
                :products="products"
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
import PurchaseInvoiceForm from '@/Components/PurchaseInvoiceForm.vue';

defineProps({
    invoice: { type: Object, required: true },
    suppliers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});
</script>
