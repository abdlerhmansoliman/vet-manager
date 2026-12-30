<template>
    <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-5">
        <!-- Header & Summary -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-stone-100">
            <div>
                <h2 class="text-base font-bold text-stone-900">
                    {{ $t('Medication Schedule') }}
                </h2>
                <p class="text-xs text-stone-500 mt-0.5">
                    {{ $t('Active courses and scheduled doses. Pending doses do not deduct stock until administered.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-stone-100 text-stone-700">
                    {{ $t(':count Active Courses', { count: activeOrdersCount }) }}
                </span>
                <span
                    v-if="pendingDosesCount > 0"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200"
                >
                    {{ $t(':count Pending Doses', { count: pendingDosesCount }) }}
                </span>
                <span
                    v-if="overdueDosesCount > 0"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                >
                    {{ $t(':count Overdue', { count: overdueDosesCount }) }}
                </span>

                <button
                    v-if="canPrescribeMedication && openVisits.length > 0"
                    type="button"
                    @click="isCourseModalOpen = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-2xs transition active:scale-95"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>{{ $t('Add Medication Course') }}</span>
                </button>
                <Link
                    v-else-if="canPrescribeMedication"
                    :href="`/portal/visits/create?case_id=${caseId}`"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 shadow-2xs transition active:scale-95"
                >
                    <span>+ {{ $t('Open Visit to Prescribe') }}</span>
                </Link>
            </div>
        </div>

        <!-- Concurrent Medications on Other Cases Banner -->
        <div
            v-if="otherCaseMedications.length > 0"
            class="p-3.5 rounded-xl bg-amber-50/80 border border-amber-200 space-y-1.5"
        >
            <div class="text-xs font-extrabold text-amber-900">
                {{ $t('Active Medications on Other Cases for This Patient') }}
            </div>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="med in otherCaseMedications"
                    :key="med.id"
                    :href="`/portal/cases/${med.case_id}`"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-white border border-amber-200 text-amber-900 hover:border-amber-400 transition"
                >
                    {{ med.case_number }}: {{ med.product_name }} ({{ med.dose_amount_base_units }} {{ med.base_unit || '' }})
                </Link>
            </div>
        </div>

        <!-- Empty State -->
        <div v-if="medicationOrders.length === 0 && singleDoses.length === 0" class="py-12 text-center text-stone-500">
            <svg class="w-10 h-10 mx-auto text-stone-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <p class="text-xs font-semibold">{{ $t('No medication courses prescribed for this case yet.') }}</p>
            <button
                v-if="canPrescribeMedication && openVisits.length > 0"
                type="button"
                @click="isCourseModalOpen = true"
                class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
            >
                {{ $t('Start First Medication Course') }}
            </button>
            <div v-else-if="canPrescribeMedication" class="mt-3 space-y-2">
                <p class="text-[11px] text-stone-400">
                    {{ $t('Open a visit first to prescribe a new medication course or administer doses.') }}
                </p>
                <Link
                    :href="`/portal/visits/create?case_id=${caseId}`"
                    class="inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                >
                    + {{ $t('Start New Visit') }}
                </Link>
            </div>
        </div>

        <!-- Medication Orders List -->
        <div v-if="medicationOrders.length > 0" class="space-y-4">
            <div
                v-for="order in medicationOrders"
                :key="order.id"
                class="rounded-2xl border border-stone-200 bg-stone-50/40 overflow-hidden"
            >
                <!-- Course Header -->
                <div class="p-4 bg-white border-b border-stone-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-extrabold text-stone-900">
                                {{ order.product_name || $t('Medication') }}
                            </h3>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                {{ order.dose_amount_base_units }} {{ order.base_unit || '' }}
                                <template v-if="order.route">&bull; {{ order.route }}</template>
                            </span>
                            <span
                                class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                                :class="orderStatusBadge(order.status)"
                            >
                                {{ orderStatusLabel(order.status) }}
                            </span>
                        </div>
                        <p class="text-xs text-stone-500">
                            {{ frequencyLabel(order.frequency) }}
                            &bull;
                            {{ $t(':days day(s)', { days: order.duration_days }) }}
                            &bull;
                            {{ $t('Progress: :done / :total', { done: order.administered_count, total: order.total_doses }) }}
                            <template v-if="order.prescribed_by_name">
                                &bull; {{ $t('By :name', { name: order.prescribed_by_name }) }}
                            </template>
                        </p>
                        <p v-if="order.instructions" class="text-xs text-stone-600 italic">
                            {{ order.instructions }}
                        </p>
                        <p v-if="order.discontinuation_reason" class="text-xs text-rose-700 font-semibold">
                            {{ $t('Stopped:') }} {{ order.discontinuation_reason }}
                        </p>
                    </div>

                    <button
                        v-if="canPrescribeMedication && order.status === 'active'"
                        type="button"
                        @click="openDiscontinueModal(order)"
                        class="self-start sm:self-auto px-3 py-1.5 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition"
                    >
                        {{ $t('Stop Course') }}
                    </button>
                </div>

                <!-- Scheduled Doses Rows -->
                <div class="divide-y divide-stone-100">
                    <div
                        v-for="dose in order.scheduled_doses"
                        :key="dose.id"
                        class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 text-xs"
                        :class="dose.is_overdue ? 'bg-rose-50/40' : ''"
                    >
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="w-7 h-7 rounded-lg bg-white border border-stone-200 flex items-center justify-center font-mono font-bold text-stone-700">
                                #{{ dose.sequence_number }}
                            </span>
                            <div>
                                <div class="font-mono font-semibold text-stone-800">
                                    {{ formatDateTime(dose.scheduled_at) }}
                                </div>
                                <div v-if="dose.status === 'administered' && dose.administered_by_name" class="text-[11px] text-emerald-700 flex flex-wrap items-center gap-1.5">
                                    <span>{{ $t('Administered by :name', { name: dose.administered_by_name }) }}</span>
                                    <span v-if="dose.administered_at">({{ formatDateTime(dose.administered_at) }})</span>
                                    <Link
                                        v-if="dose.visit_id"
                                        :href="`/portal/visits/${dose.visit_id}`"
                                        class="px-1.5 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200 font-semibold hover:underline"
                                    >
                                        {{ dose.visit_title || $t('View Visit') }}
                                    </Link>
                                </div>
                                <div v-else-if="dose.status === 'skipped' && dose.skip_reason" class="text-[11px] text-stone-500">
                                    {{ $t('Skipped:') }} {{ dose.skip_reason }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold"
                                :class="doseStatusBadge(dose)"
                            >
                                {{ doseStatusLabel(dose) }}
                            </span>

                            <template v-if="canPrescribeMedication && order.status === 'active' && dose.status === 'pending'">
                                <button
                                    type="button"
                                    @click="openAdministerModal(dose)"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                                >
                                    {{ $t('Administer') }}
                                </button>
                                <button
                                    type="button"
                                    @click="openSkipModal(dose)"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-stone-700 bg-white hover:bg-stone-100 border border-stone-200 transition"
                                >
                                    {{ $t('Skip') }}
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Direct / Single Doses Administered in Visits -->
        <div v-if="singleDoses.length > 0" class="space-y-3 pt-2 border-t border-stone-100">
            <h3 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                {{ $t('Direct / Single Doses Administered in Visits') }} ({{ singleDoses.length }})
            </h3>
            <div class="divide-y divide-stone-100 rounded-2xl border border-stone-200 bg-stone-50/40">
                <div
                    v-for="d in singleDoses"
                    :key="d.id"
                    class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
                >
                    <div class="space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-stone-900">{{ d.product_name || $t('Medication') }}</span>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                {{ d.dose_amount_base_units }} {{ d.base_unit || '' }}
                                <template v-if="d.route_administered">&bull; {{ d.route_administered }}</template>
                            </span>
                            <Link
                                v-if="d.visit_id"
                                :href="`/portal/visits/${d.visit_id}`"
                                class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white text-emerald-700 border border-emerald-200 hover:underline"
                            >
                                {{ d.visit_title || $t('View Visit') }}
                            </Link>
                        </div>
                        <div class="text-[11px] text-stone-500">
                            <span v-if="d.administered_by_name">{{ $t('Administered by :name', { name: d.administered_by_name }) }} &bull; </span>
                            <span class="font-mono">{{ formatDateTime(d.created_at) }}</span>
                        </div>
                        <p v-if="d.clinical_notes" class="text-[11px] text-stone-600 italic">{{ d.clinical_notes }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-100 text-emerald-800 self-start sm:self-auto">
                        {{ $t('Administered') }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Start Course Modal -->
        <MedicationCourseModal
            :show="isCourseModalOpen"
            :case-id="caseId"
            :products="products"
            :open-visits="openVisits"
            :active-patient-medications="activePatientMedications"
            @close="isCourseModalOpen = false"
        />

        <!-- Administer Scheduled Dose Modal -->
        <div
            v-if="administeringDose"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="administeringDose = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ $t('Confirm Dose Administration') }} (#{{ administeringDose.sequence_number }})
                </h3>
                <form @submit.prevent="submitAdminister" class="space-y-4">
                    <div v-if="openVisits.length > 0">
                        <label for="administer_visit_id" class="block text-xs font-bold text-stone-700">
                            {{ $t('Link to Open Visit (Optional)') }}
                        </label>
                        <select
                            id="administer_visit_id"
                            v-model="administerForm.visit_id"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900"
                        >
                            <option value="">{{ $t('No visit link (Case level)') }}</option>
                            <option v-for="v in openVisits" :key="v.id" :value="v.id">{{ v.title }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="administer_notes" class="block text-xs font-bold text-stone-700">
                            {{ $t('Clinical Notes (Optional)') }}
                        </label>
                        <textarea
                            id="administer_notes"
                            v-model="administerForm.clinical_notes"
                            rows="2"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                        />
                    </div>
                    <div
                        v-if="Object.keys(administerForm.errors).length > 0"
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 space-y-1"
                    >
                        <p
                            v-for="(msg, key) in administerForm.errors"
                            :key="key"
                            class="text-xs text-rose-700 font-semibold"
                        >
                            {{ msg }}
                        </p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            @click="administeringDose = null"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="administerForm.processing"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50"
                        >
                            {{ administerForm.processing ? $t('Saving...') : $t('Confirm & Deduct Stock') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Skip Scheduled Dose Modal -->
        <div
            v-if="skippingDose"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="skippingDose = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ $t('Skip Scheduled Dose') }} (#{{ skippingDose.sequence_number }})
                </h3>
                <form @submit.prevent="submitSkip" class="space-y-4">
                    <div>
                        <label for="skip_reason" class="block text-xs font-bold text-stone-700">
                            {{ $t('Reason for Skipping') }} *
                        </label>
                        <textarea
                            id="skip_reason"
                            v-model="skipForm.reason"
                            rows="2"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                        />
                        <p v-if="skipForm.errors.reason" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ skipForm.errors.reason }}
                        </p>
                    </div>
                    <div
                        v-if="Object.keys(skipForm.errors).some((k) => k !== 'reason')"
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 space-y-1"
                    >
                        <p
                            v-for="(msg, key) in skipForm.errors"
                            v-show="key !== 'reason'"
                            :key="key"
                            class="text-xs text-rose-700 font-semibold"
                        >
                            {{ msg }}
                        </p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            @click="skippingDose = null"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="skipForm.processing"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-stone-700 hover:bg-stone-800 disabled:opacity-50"
                        >
                            {{ skipForm.processing ? $t('Saving...') : $t('Confirm Skip') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Discontinue Course Modal -->
        <div
            v-if="discontinuingOrder"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="discontinuingOrder = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ $t('Stop Medication Course') }}
                </h3>
                <p class="text-xs text-stone-500">
                    {{ $t('Remaining pending doses will be cancelled. Administered doses remain in the medical record.') }}
                </p>
                <form @submit.prevent="submitDiscontinue" class="space-y-4">
                    <div>
                        <label for="discontinue_reason" class="block text-xs font-bold text-stone-700">
                            {{ $t('Reason for Stopping') }} *
                        </label>
                        <textarea
                            id="discontinue_reason"
                            v-model="discontinueForm.reason"
                            rows="2"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                        />
                        <p v-if="discontinueForm.errors.reason" class="text-xs text-rose-600 mt-1 font-semibold">
                            {{ discontinueForm.errors.reason }}
                        </p>
                    </div>
                    <div
                        v-if="Object.keys(discontinueForm.errors).some((k) => k !== 'reason')"
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 space-y-1"
                    >
                        <p
                            v-for="(msg, key) in discontinueForm.errors"
                            v-show="key !== 'reason'"
                            :key="key"
                            class="text-xs text-rose-700 font-semibold"
                        >
                            {{ msg }}
                        </p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            @click="discontinuingOrder = null"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="discontinueForm.processing"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50"
                        >
                            {{ discontinueForm.processing ? $t('Saving...') : $t('Stop Course') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import MedicationCourseModal from '@/Components/MedicationCourseModal.vue';

const props = defineProps({
    caseId: {
        type: String,
        required: true,
    },
    medicationOrders: {
        type: Array,
        default: () => [],
    },
    singleDoses: {
        type: Array,
        default: () => [],
    },
    activePatientMedications: {
        type: Array,
        default: () => [],
    },
    products: {
        type: Array,
        default: () => [],
    },
    openVisits: {
        type: Array,
        default: () => [],
    },
    canPrescribeMedication: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'en');

const isCourseModalOpen = ref(false);
const administeringDose = ref(null);
const skippingDose = ref(null);
const discontinuingOrder = ref(null);

const administerForm = useForm({
    visit_id: '',
    clinical_notes: '',
});

const skipForm = useForm({
    reason: '',
});

const discontinueForm = useForm({
    reason: '',
});

const activeOrdersCount = computed(() => props.medicationOrders.filter((o) => o.status === 'active').length);
const pendingDosesCount = computed(() => props.medicationOrders.reduce((sum, o) => sum + (Number(o.pending_count) || 0), 0));
const overdueDosesCount = computed(() => props.medicationOrders.reduce((sum, o) => sum + (Number(o.overdue_count) || 0), 0));
const otherCaseMedications = computed(() => props.activePatientMedications.filter((m) => !m.is_current_case));

const openAdministerModal = (dose) => {
    administerForm.reset();
    administerForm.clearErrors();
    administerForm.visit_id = props.openVisits[0]?.id || '';
    administeringDose.value = dose;
};

const submitAdminister = () => {
    if (!administeringDose.value) return;
    administerForm.post(`/portal/scheduled-doses/${administeringDose.value.id}/administer`, {
        preserveScroll: true,
        onSuccess: () => {
            administeringDose.value = null;
        },
    });
};

const openSkipModal = (dose) => {
    skipForm.reset();
    skipForm.clearErrors();
    skippingDose.value = dose;
};

const submitSkip = () => {
    if (!skippingDose.value) return;
    skipForm.post(`/portal/scheduled-doses/${skippingDose.value.id}/skip`, {
        preserveScroll: true,
        onSuccess: () => {
            skippingDose.value = null;
        },
    });
};

const openDiscontinueModal = (order) => {
    discontinueForm.reset();
    discontinueForm.clearErrors();
    discontinuingOrder.value = order;
};

const submitDiscontinue = () => {
    if (!discontinuingOrder.value) return;
    discontinueForm.post(`/portal/medication-orders/${discontinuingOrder.value.id}/discontinue`, {
        preserveScroll: true,
        onSuccess: () => {
            discontinuingOrder.value = null;
        },
    });
};

const FREQUENCY_MAP = {
    once: 'Single Dose (Once)',
    q6h: 'Every 6 Hours (q6h)',
    q8h: 'Every 8 Hours (q8h)',
    q12h: 'Every 12 Hours (q12h)',
    q24h: 'Once Daily (q24h)',
    q48h: 'Every 48 Hours (q48h)',
};

const frequencyLabel = (freq) => (FREQUENCY_MAP[freq] ? trans(FREQUENCY_MAP[freq]) : freq);

const orderStatusBadge = (status) => {
    if (status === 'active') return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
    if (status === 'discontinued') return 'bg-rose-50 text-rose-700 border border-rose-200';
    return 'bg-stone-100 text-stone-700 border border-stone-200';
};

const orderStatusLabel = (status) => {
    if (status === 'active') return trans('Active');
    if (status === 'discontinued') return trans('Discontinued');
    return trans('Completed');
};

const doseStatusBadge = (dose) => {
    if (dose.status === 'administered') return 'bg-emerald-100 text-emerald-800';
    if (dose.status === 'skipped') return 'bg-stone-200 text-stone-700';
    if (dose.status === 'cancelled') return 'bg-stone-100 text-stone-400 line-through';
    if (dose.is_overdue) return 'bg-rose-100 text-rose-800';
    return 'bg-amber-100 text-amber-800';
};

const doseStatusLabel = (dose) => {
    if (dose.status === 'administered') return trans('Administered');
    if (dose.status === 'skipped') return trans('Skipped');
    if (dose.status === 'cancelled') return trans('Cancelled');
    if (dose.is_overdue) return trans('Overdue');
    return trans('Pending');
};

const formatDateTime = (iso) => {
    if (!iso) return '';
    try {
        return new Intl.DateTimeFormat(currentLocale.value === 'ar' ? 'ar-EG' : 'en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
};
</script>
