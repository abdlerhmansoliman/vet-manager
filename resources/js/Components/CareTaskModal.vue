<template>
    <div
        v-if="show"
        role="dialog"
        aria-modal="true"
        aria-labelledby="care-task-modal-title"
        class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                <div>
                    <h3 id="care-task-modal-title" class="text-base font-extrabold text-stone-900">
                        {{ $t('Schedule Follow-up / Care Task') }}
                    </h3>
                    <p class="text-xs text-stone-500 mt-0.5">
                        {{ $t('Schedule a one-time or recurring procedure (wound dressing, suture removal, checkup).') }}
                    </p>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    :aria-label="$t('Close modal')"
                    class="text-stone-400 hover:text-stone-700 p-1 rounded-lg transition"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <!-- Case Selector (when opened from Clinical Plan page) -->
                <div v-if="!fixedCaseId">
                    <label for="care_case_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Clinical Case') }} *
                    </label>
                    <select
                        id="care_case_id"
                        v-model="selectedCaseId"
                        required
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    >
                        <option value="" disabled>{{ $t('Select active case...') }}</option>
                        <option v-for="c in activeCases" :key="c.id" :value="c.id">
                            {{ c.case_number }} — {{ c.patient_name }} ({{ c.chief_complaint }})
                        </option>
                    </select>
                </div>

                <!-- Optional Clinic Service Catalog Selection -->
                <div>
                    <label for="care_service_id" class="block text-xs font-bold text-stone-700">
                        {{ $t('Service from Catalog (Optional)') }}
                    </label>
                    <select
                        id="care_service_id"
                        v-model="form.clinic_service_id"
                        @change="onServiceChange"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    >
                        <option value="">{{ $t('Custom Task (Enter Title Manually)') }}</option>
                        <option v-for="srv in clinicServices" :key="srv.id" :value="srv.id">
                            {{ srv.name }} ({{ Number(srv.default_price) > 0 ? `${srv.default_price} ${currency}` : $t('Free / Included') }})
                        </option>
                    </select>
                    <p v-if="form.errors.clinic_service_id" class="text-xs text-rose-600 mt-1 font-semibold">
                        {{ form.errors.clinic_service_id }}
                    </p>
                </div>

                <!-- Task Title & Category -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="care_title" class="block text-xs font-bold text-stone-700">
                            {{ $t('Task Title') }} *
                        </label>
                        <input
                            id="care_title"
                            v-model="form.title"
                            type="text"
                            required
                            :placeholder="$t('e.g. Wound Dressing Change')"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.title" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.title }}
                        </p>
                    </div>

                    <div>
                        <label for="care_category" class="block text-xs font-bold text-stone-700">
                            {{ $t('Category') }}
                        </label>
                        <select
                            id="care_category"
                            v-model="form.category"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="wound_care">{{ $t('Wound Care / Dressing') }}</option>
                            <option value="clinical_check">{{ $t('Clinical Check') }}</option>
                            <option value="follow_up">{{ $t('Follow-up Exam') }}</option>
                            <option value="surgery">{{ $t('Surgery / Suturing') }}</option>
                            <option value="suture_removal">{{ $t('Suture Removal') }}</option>
                            <option value="lab_sample">{{ $t('Lab Sample') }}</option>
                            <option value="imaging">{{ $t('Ultrasound / Imaging') }}</option>
                            <option value="vaccination">{{ $t('Vaccination') }}</option>
                            <option value="other">{{ $t('Other') }}</option>
                        </select>
                    </div>
                </div>

                <!-- Due Date, Optional Time & Price -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="care_due_date" class="block text-xs font-bold text-stone-700">
                            {{ $t('Due Date') }} *
                        </label>
                        <input
                            id="care_due_date"
                            v-model="form.due_date"
                            type="date"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.due_date" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.due_date }}
                        </p>
                    </div>

                    <div>
                        <label for="care_due_time" class="block text-xs font-bold text-stone-700">
                            {{ $t('Time (Optional)') }}
                        </label>
                        <input
                            id="care_due_time"
                            v-model="form.due_time"
                            type="time"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.due_time" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.due_time }}
                        </p>
                    </div>

                    <div>
                        <label for="care_unit_price" class="block text-xs font-bold text-stone-700">
                            {{ $t('Price (:currency)', { currency }) }}
                        </label>
                        <input
                            id="care_unit_price"
                            v-model="form.unit_price"
                            type="number"
                            step="0.01"
                            min="0"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.unit_price" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.unit_price }}
                        </p>
                    </div>
                </div>

                <!-- Recurrence & Occurrences -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="care_recurrence" class="block text-xs font-bold text-stone-700">
                            {{ $t('Repeat Schedule') }}
                        </label>
                        <select
                            id="care_recurrence"
                            v-model="form.recurrence"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="once">{{ $t('One-time') }}</option>
                            <option value="daily">{{ $t('Daily') }}</option>
                            <option value="every_2_days">{{ $t('Every 2 Days') }}</option>
                            <option value="every_3_days">{{ $t('Every 3 Days') }}</option>
                            <option value="weekly">{{ $t('Weekly') }}</option>
                        </select>
                    </div>

                    <div v-if="form.recurrence !== 'once'">
                        <label for="care_occurrences" class="block text-xs font-bold text-stone-700">
                            {{ $t('Number of Times') }} *
                        </label>
                        <input
                            id="care_occurrences"
                            v-model.number="form.occurrences"
                            type="number"
                            min="1"
                            max="90"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.occurrences" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ form.errors.occurrences }}
                        </p>
                    </div>
                </div>

                <!-- Assigned Veterinarian -->
                <div v-if="clinicStaff.length > 0">
                    <label for="care_assigned_to" class="block text-xs font-bold text-stone-700">
                        {{ $t('Assigned Veterinarian') }}
                    </label>
                    <select
                        id="care_assigned_to"
                        v-model="form.assigned_to_user_id"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    >
                        <option value="">{{ $t('Case Primary Veterinarian') }}</option>
                        <option v-for="doc in clinicStaff" :key="doc.id" :value="doc.id">
                            {{ doc.name }}
                        </option>
                    </select>
                </div>

                <!-- Notes -->
                <div>
                    <label for="care_notes" class="block text-xs font-bold text-stone-700">
                        {{ $t('Clinical Instructions / Notes') }}
                    </label>
                    <textarea
                        id="care_notes"
                        v-model="form.notes"
                        rows="2"
                        :placeholder="$t('Optional instructions for the care team...')"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>

                <!-- Catch-all errors -->
                <div
                    v-if="Object.keys(form.errors).some((k) => !['clinic_service_id', 'title', 'due_date', 'due_time', 'unit_price', 'occurrences'].includes(k))"
                    class="p-3 rounded-xl bg-rose-50 border border-rose-200 space-y-1"
                >
                    <p
                        v-for="(msg, key) in form.errors"
                        v-show="!['clinic_service_id', 'title', 'due_date', 'due_time', 'unit_price', 'occurrences'].includes(key)"
                        :key="key"
                        class="text-xs text-rose-700 font-semibold"
                    >
                        {{ msg }}
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-stone-100">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
                    >
                        {{ $t('Cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing || !effectiveCaseId"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 shadow-2xs transition"
                    >
                        {{ form.processing ? $t('Saving...') : $t('Schedule Task') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    show: { type: Boolean, default: false },
    fixedCaseId: { type: String, default: '' },
    activeCases: { type: Array, default: () => [] },
    clinicServices: { type: Array, default: () => [] },
    clinicStaff: { type: Array, default: () => [] },
    defaultDate: { type: String, default: '' },
    currency: { type: String, default: 'USD' },
});

const emit = defineEmits(['close', 'created']);

const selectedCaseId = ref(props.fixedCaseId || '');
const effectiveCaseId = computed(() => props.fixedCaseId || selectedCaseId.value);

const todayStr = () => new Date().toISOString().slice(0, 10);

const form = useForm({
    clinic_service_id: '',
    title: '',
    category: 'wound_care',
    due_date: props.defaultDate || todayStr(),
    due_time: '',
    unit_price: '0.00',
    recurrence: 'once',
    occurrences: 3,
    assigned_to_user_id: '',
    notes: '',
});

watch(
    () => props.show,
    (visible) => {
        if (visible) {
            form.clearErrors();
            selectedCaseId.value = props.fixedCaseId || (props.activeCases[0]?.id ?? '');
            form.due_date = props.defaultDate || todayStr();
        }
    }
);

const onServiceChange = () => {
    const srv = props.clinicServices.find((s) => s.id === form.clinic_service_id);
    if (srv) {
        form.title = srv.name;
        form.category = srv.category || 'other';
        form.unit_price = srv.default_price || '0.00';
    }
};

const submit = () => {
    if (!effectiveCaseId.value) return;
    form.post(`/portal/cases/${effectiveCaseId.value}/care-tasks`, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('clinic_service_id', 'title', 'due_time', 'notes');
            form.category = 'wound_care';
            form.unit_price = '0.00';
            form.recurrence = 'once';
            form.occurrences = 3;
            emit('created');
            emit('close');
        },
    });
};
</script>
