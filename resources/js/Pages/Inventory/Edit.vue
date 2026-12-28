<template>
    <ClinicLayout :title="$t('Edit Product')">
        <div class="max-w-3xl mx-auto space-y-6 pb-12">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Edit Product') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Update medication specifications, packaging, default tax, and pricing.') }}
                    </p>
                </div>

                <Link
                    :href="`/portal/inventory/${product.id}`"
                    class="inline-flex items-center space-x-1.5 rtl:space-x-reverse text-xs font-semibold text-stone-600 hover:text-stone-900 transition"
                >
                    <span class="inline-block rtl:rotate-180">&larr;</span>
                    <span>{{ $t('Back to Product') }}</span>
                </Link>
            </div>

            <form @submit.prevent="submit" class="space-y-6">
                <!-- Identification -->
                <section class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-2xs space-y-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Product Identification') }}
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Medication / Item Name') }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="name"
                                v-model="form.name"
                                type="text"
                                required
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <label for="sku" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('SKU / Catalog Code') }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="sku"
                                v-model="form.sku"
                                type="text"
                                required
                                dir="ltr"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm uppercase text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.sku" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.sku }}</p>
                        </div>
                    </div>
                </section>

                <!-- Packaging & Base Unit -->
                <section class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-2xs space-y-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Measurement & Packaging') }}
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="base_unit" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Base Unit') }}
                            </label>
                            <select
                                id="base_unit"
                                v-model="form.base_unit"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            >
                                <option value="ml">ml</option>
                                <option value="mg">mg</option>
                                <option value="tablet">{{ $t('Tablet / Pill') }}</option>
                                <option value="drop">{{ $t('Drop') }}</option>
                                <option value="piece">{{ $t('Piece') }}</option>
                                <option value="gram">{{ $t('Gram (g)') }}</option>
                            </select>
                        </div>

                        <div>
                            <label for="packaging_factor" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Content per Container') }}
                            </label>
                            <input
                                id="packaging_factor"
                                :value="form.packaging_factor"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.packaging_factor = sanitizeNumericValue($event.target.value)"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm tabular-nums text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.packaging_factor" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.packaging_factor }}</p>
                        </div>

                        <div>
                            <label for="package_description" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Package Description') }}
                            </label>
                            <input
                                id="package_description"
                                v-model="form.package_description"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                        </div>
                    </div>
                </section>

                <!-- Regulatory -->
                <section class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-2xs space-y-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Controlled Substance Regulatory') }}
                    </h2>

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <label class="flex items-center space-x-2.5 rtl:space-x-reverse cursor-pointer">
                            <input
                                v-model="form.is_controlled"
                                type="checkbox"
                                class="w-4 h-4 rounded text-amber-600 focus:ring-amber-500 border-stone-300"
                            />
                            <div>
                                <span class="block text-sm font-bold text-stone-900">{{ $t('Controlled Substance') }}</span>
                                <span class="block text-xs text-stone-500">{{ $t('Requires dual-signature witness verification on wastage / discarding.') }}</span>
                            </div>
                        </label>

                        <div v-if="form.is_controlled" class="sm:w-56">
                            <label for="controlled_schedule" class="block text-[11px] font-bold text-stone-500 uppercase mb-1">
                                {{ $t('DEA Schedule') }}
                            </label>
                            <select
                                id="controlled_schedule"
                                v-model="form.controlled_schedule"
                                class="w-full rounded-xl border border-amber-300 bg-amber-50/40 px-3 py-2 text-sm text-stone-900"
                            >
                                <option value="II">Schedule II</option>
                                <option value="III">Schedule III</option>
                                <option value="IV">Schedule IV</option>
                                <option value="V">Schedule V</option>
                            </select>
                        </div>
                    </div>
                </section>

                <!-- Alerts, Tax & Pricing -->
                <section class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-2xs space-y-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-stone-700 border-b border-stone-100 pb-2">
                        {{ $t('Inventory Alerts & Pricing') }}
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="reorder_threshold" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Low-Stock Alert Threshold') }} ({{ form.base_unit }})
                            </label>
                            <input
                                id="reorder_threshold"
                                :value="form.reorder_threshold"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.reorder_threshold = sanitizeNumericValue($event.target.value)"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm tabular-nums text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                        </div>

                        <div>
                            <label for="tax_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Default Tax') }}
                            </label>
                            <select
                                id="tax_id"
                                v-model="form.tax_id"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            >
                                <option value="">{{ $t('No Tax (0%)') }}</option>
                                <option v-for="tax in taxes" :key="tax.id" :value="tax.id">
                                    {{ tax.name }} ({{ tax.type === 'fixed' ? `${tax.rate} ${currency}` : `${tax.rate}%` }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="default_purchase_price" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Default Purchase Price') }} ({{ currency }})
                            </label>
                            <input
                                id="default_purchase_price"
                                :value="form.default_purchase_price"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.default_purchase_price = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm tabular-nums text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.default_purchase_price" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.default_purchase_price }}</p>
                        </div>

                        <div>
                            <label for="selling_price" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Selling Price') }} ({{ currency }})
                            </label>
                            <input
                                id="selling_price"
                                :value="form.selling_price"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.selling_price = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm tabular-nums text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.selling_price" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.selling_price }}</p>
                        </div>
                    </div>
                </section>

                <div class="pt-2 flex items-center justify-end space-x-3 rtl:space-x-reverse">
                    <Link
                        :href="`/portal/inventory/${product.id}`"
                        class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold text-stone-600 hover:bg-stone-100 transition"
                    >
                        {{ $t('Cancel') }}
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-6 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition disabled:opacity-50"
                    >
                        {{ form.processing ? $t('Saving...') : $t('Save Changes') }}
                    </button>
                </div>
            </form>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    product: { type: Object, required: true },
    taxes: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});

const form = useForm({
    name: props.product.name || '',
    sku: props.product.sku || '',
    base_unit: props.product.base_unit || 'ml',
    packaging_factor: props.product.packaging_factor || '1',
    package_description: props.product.package_description || '',
    is_controlled: Boolean(props.product.is_controlled),
    controlled_schedule: props.product.controlled_schedule || 'III',
    reorder_threshold: props.product.reorder_threshold || '0',
    tax_id: props.product.tax_id || '',
    default_purchase_price: props.product.default_purchase_price || '',
    selling_price: props.product.selling_price || '',
});

const submit = () => {
    form.put(`/portal/inventory/${props.product.id}`);
};
</script>
