<template>
    <div
        v-if="show"
        role="dialog"
        aria-modal="true"
        aria-labelledby="medication-course-modal-title"
        class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="handleClose"
    >
        <div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                <div>
                    <h3 id="medication-course-modal-title" class="text-base font-extrabold text-stone-900">
                        {{ $t('Start Medication Course') }}
                    </h3>
                    <p class="text-xs text-stone-500 mt-0.5">
                        {{ $t('First dose is administered & deducted now; remaining doses are scheduled automatically.') }}
                    </p>
                </div>
                <button
                    type="button"
                    @click="handleClose"
                    :aria-label="$t('Close modal')"
                    class="text-stone-400 hover:text-stone-700 p-1 rounded-lg transition"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Concurrent Active Medications Safety Alert -->
            <div
                v-if="activePatientMedications.length > 0"
                class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 space-y-1.5"
            >
                <div class="flex items-center gap-2 text-xs font-extrabold text-amber-900">
                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <span>{{ $t('Active Medications Already Prescribed for This Patient') }}</span>
                </div>
                <ul class="space-y-1 text-[11px] text-amber-900">
                    <li v-for="med in activePatientMedications" :key="med.id" class="flex flex-wrap items-center gap-1.5">
                        <span class="font-bold">{{ med.product_name }}</span>
                        <span class="font-mono">({{ med.dose_amount_base_units }} {{ med.base_unit || '' }})</span>
                        <span v-if="med.case_number" class="text-amber-700">&bull; {{ med.case_number }}</span>
                        <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">
                            {{ $t(':count pending', { count: med.pending_count ?? 0 }) }}
                        </span>
                    </li>
                </ul>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label for="course_product_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Medication / Product') }} *
                    </label>
                    <ProductSelect
                        input-id="course_product_id"
                        v-model="form.product_id"
                        :products="products"
                        :show-stock="true"
                        :disable-out-of-stock="true"
                        :placeholder="$t('Search or select medication...')"
                        :error="form.errors.product_id"
                        :required="true"
                    />
                    <p v-if="form.errors.product_id" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.product_id }}
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="course_dose_amount" class="block text-xs font-bold text-stone-700">
                            {{ $t('Dose Quantity') }} *
                            <span v-if="selectedProduct?.base_unit" class="text-emerald-700 font-mono">
                                ({{ selectedProduct.base_unit }})
                            </span>
                        </label>
                        <input
                            id="course_dose_amount"
                            v-model="form.dose_amount_base_units"
                            type="number"
                            step="0.0001"
                            min="0.0001"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.dose_amount_base_units" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.dose_amount_base_units }}
                        </p>
                    </div>

                    <div>
                        <label for="course_route" class="block text-xs font-bold text-stone-700">
                            {{ $t('Route') }}
                        </label>
                        <select
                            id="course_route"
                            v-model="form.route"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="IM">{{ $t('IM (Intramuscular)') }}</option>
                            <option value="IV">{{ $t('IV (Intravenous)') }}</option>
                            <option value="SC">{{ $t('SC (Subcutaneous)') }}</option>
                            <option value="PO">{{ $t('PO (Oral)') }}</option>
                            <option value="Topical">{{ $t('Topical') }}</option>
                            <option value="Other">{{ $t('Other') }}</option>
                        </select>
                        <p v-if="form.errors.route" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.route }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="course_frequency" class="block text-xs font-bold text-stone-700">
                            {{ $t('Frequency') }} *
                        </label>
                        <select
                            id="course_frequency"
                            v-model="form.frequency"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="q24h">{{ $t('Once Daily (q24h)') }}</option>
                            <option value="q12h">{{ $t('Every 12 Hours (q12h)') }}</option>
                            <option value="q8h">{{ $t('Every 8 Hours (q8h)') }}</option>
                            <option value="q6h">{{ $t('Every 6 Hours (q6h)') }}</option>
                            <option value="q48h">{{ $t('Every 48 Hours (q48h)') }}</option>
                            <option value="once">{{ $t('Single Dose (Once)') }}</option>
                        </select>
                        <p v-if="form.errors.frequency" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.frequency }}
                        </p>
                    </div>

                    <div v-if="form.frequency !== 'once'">
                        <label for="course_duration_days" class="block text-xs font-bold text-stone-700">
                            {{ $t('Duration (Days)') }} *
                        </label>
                        <input
                            id="course_duration_days"
                            v-model="form.duration_days"
                            type="number"
                            min="1"
                            max="90"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.duration_days" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.duration_days }}
                        </p>
                    </div>
                </div>

                <div v-if="!fixedVisitId && openVisits.length > 0">
                    <label for="course_visit_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Link First Dose to Open Visit') }} *
                    </label>
                    <select
                        id="course_visit_id"
                        v-model="form.visit_id"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    >
                        <option v-for="v in openVisits" :key="v.id" :value="v.id">
                            {{ v.title }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="course_instructions" class="block text-xs font-bold text-stone-700">
                        {{ $t('Instructions / Notes') }}
                    </label>
                    <textarea
                        id="course_instructions"
                        v-model="form.instructions"
                        rows="2"
                        :placeholder="$t('Optional administration instructions...')"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                    <p v-if="form.errors.instructions" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.instructions }}
                    </p>
                </div>

                <!-- Live Schedule Preview -->
                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-xs text-emerald-900">
                    <span class="font-bold">
                        {{ $t('Total Doses: :total', { total: previewTotalDoses }) }}
                    </span>
                    &mdash;
                    <span v-if="previewTotalDoses === 1">
                        {{ $t('1 dose will be administered & deducted from inventory immediately.') }}
                    </span>
                    <span v-else>
                        {{ $t('Dose #1 will be administered & deducted now; :pending remaining doses will be scheduled as pending.', { pending: previewTotalDoses - 1 }) }}
                    </span>
                </div>

                <!-- Catch-all error feedback for stock or business rule errors -->
                <div
                    v-if="Object.keys(form.errors).some(k => !['product_id', 'dose_amount_base_units', 'route', 'frequency', 'duration_days', 'instructions'].includes(k))"
                    class="p-3 rounded-xl bg-rose-50 border border-rose-200"
                >
                    <p
                        v-for="(msg, key) in form.errors"
                        v-show="!['product_id', 'dose_amount_base_units', 'route', 'frequency', 'duration_days', 'instructions'].includes(key)"
                        :key="key"
                        class="text-xs text-rose-700 font-semibold"
                    >
                        {{ msg }}
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-stone-100">
                    <button
                        type="button"
                        @click="handleClose"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
                    >
                        {{ $t('Cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 shadow-2xs transition"
                    >
                        {{ form.processing ? $t('Saving...') : $t('Start Course & Administer Dose #1') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ProductSelect from '@/Components/ProductSelect.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    caseId: {
        type: String,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
    openVisits: {
        type: Array,
        default: () => [],
    },
    fixedVisitId: {
        type: String,
        default: null,
    },
    activePatientMedications: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'created']);

const form = useForm({
    product_id: '',
    dose_amount_base_units: '',
    route: 'IM',
    frequency: 'q24h',
    duration_days: 5,
    visit_id: props.fixedVisitId || props.openVisits[0]?.id || '',
    instructions: '',
});

watch(
    () => props.show,
    (visible) => {
        if (visible) {
            form.clearErrors();
            form.visit_id = props.fixedVisitId || props.openVisits[0]?.id || '';
        }
    }
);

const selectedProduct = computed(() => props.products.find((p) => p.id === form.product_id) || null);

const previewTotalDoses = computed(() => {
    const days = Math.max(1, Number(form.duration_days) || 1);
    switch (form.frequency) {
        case 'once':
            return 1;
        case 'q6h':
            return days * 4;
        case 'q8h':
            return days * 3;
        case 'q12h':
            return days * 2;
        case 'q48h':
            return Math.ceil(days / 2);
        case 'q24h':
        default:
            return days;
    }
});

const handleClose = () => {
    emit('close');
};

const submit = () => {
    form.post(`/portal/cases/${props.caseId}/medication-orders`, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('product_id', 'dose_amount_base_units', 'instructions');
            form.route = 'IM';
            form.frequency = 'q24h';
            form.duration_days = 5;
            form.visit_id = props.fixedVisitId || props.openVisits[0]?.id || '';
            emit('created');
            emit('close');
        },
    });
};
</script>
