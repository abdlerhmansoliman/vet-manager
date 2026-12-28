<template>
    <ClinicLayout :title="$t('Add Supplier')">
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Add Supplier') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Register a new pharmaceutical distributor or clinic vendor.') }}
                    </p>
                </div>

                <Link href="/portal/suppliers" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Suppliers') }}
                </Link>
            </div>

            <SupplierForm />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import SupplierForm from '@/Components/SupplierForm.vue';
</script>
