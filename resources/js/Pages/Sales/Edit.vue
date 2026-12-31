<template>
    <ClinicLayout :title="`${$t('Edit')} ${invoice.invoice_number}`">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Edit Sales Invoice') }} <span class="font-mono text-emerald-700">{{ invoice.invoice_number }}</span>
                    </h1>
                </div>
                <Link :href="`/portal/sales/${invoice.id}`" class="text-xs font-semibold text-emerald-700 hover:underline">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Invoice') }}
                </Link>
            </div>

            <PharmacySaleForm
                v-if="invoice.sale_type === 'pharmacy'"
                :invoice="invoice"
                :clients="clients"
                :products="products"
                :taxes="taxes"
                :discounts="discounts"
                :currency="currency"
            />
            <SalesInvoiceForm
                v-else
                :invoice="invoice"
                :clients="clients"
                :cases="cases"
                :products="products"
                :services="services"
                :taxes="taxes"
                :discounts="discounts"
                :currency="currency"
                :initial-items="newUnbilledItems"
            />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import SalesInvoiceForm from '@/Components/Sales/SalesInvoiceForm.vue';
import PharmacySaleForm from '@/Components/Sales/PharmacySaleForm.vue';

defineProps({
    invoice: { type: Object, required: true },
    clients: { type: Array, default: () => [] },
    cases: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    newUnbilledItems: { type: Array, default: () => [] },
});
</script>
