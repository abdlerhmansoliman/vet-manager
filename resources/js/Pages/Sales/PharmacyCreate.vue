<template>
    <ClinicLayout :title="$t('Direct Pharmacy Sale')">
        <div class="max-w-6xl mx-auto space-y-6 pb-12">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Direct Pharmacy Sale') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Fast over-the-counter medication sale for walk-in or registered clients with automatic FEFO stock deduction.') }}
                    </p>
                </div>
                <Link href="/portal/sales" class="text-xs font-semibold text-emerald-700 hover:underline">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Sales') }}
                </Link>
            </div>

            <PharmacySaleForm
                :clients="clients"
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
import PharmacySaleForm from '@/Components/Sales/PharmacySaleForm.vue';

defineProps({
    clients: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    discounts: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});
</script>
