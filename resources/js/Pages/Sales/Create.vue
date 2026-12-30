<template>
    <ClinicLayout :title="$t('New Sales Invoice')">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('New Sales Invoice') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Bill administered doses, completed clinical services, and take-home pharmacy medications.') }}
                    </p>
                </div>
                <Link href="/portal/sales" class="text-xs font-semibold text-emerald-700 hover:underline">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Sales') }}
                </Link>
            </div>

            <SalesInvoiceForm
                :clients="clients"
                :cases="cases"
                :products="products"
                :services="services"
                :taxes="taxes"
                :discounts="discounts"
                :currency="currency"
                :selected-client-id="selectedClientId"
                :selected-patient-id="selectedPatientId"
                :selected-case-id="selectedCaseId"
                :selected-reproductive-case-id="selectedReproductiveCaseId"
                :initial-items="initialItems"
            />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import SalesInvoiceForm from '@/Components/Sales/SalesInvoiceForm.vue';

defineProps({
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
</script>
