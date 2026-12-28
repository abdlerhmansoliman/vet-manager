<template>
    <ClinicLayout :title="$t('New Purchase Invoice')">
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('New Purchase Invoice') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Create a supplier purchase invoice and receive stock batches into inventory.') }}
                    </p>
                </div>

                <Link href="/portal/purchases" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Purchases') }}
                </Link>
            </div>

            <PurchaseInvoiceForm
                :suppliers="suppliers"
                :products="products"
                :taxes="taxes"
                :discounts="discounts"
                :currency="currency"
                :selected-product-id="selectedProductId"
            />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import PurchaseInvoiceForm from '@/Components/PurchaseInvoiceForm.vue';

defineProps({
    suppliers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    selectedProductId: { type: String, default: '' },
});
</script>
