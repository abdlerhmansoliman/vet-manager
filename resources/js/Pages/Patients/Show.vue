<template>
    <ClinicLayout :title="`Patient: ${patient.name_or_tag}`">
        <div class="space-y-6">
            <!-- LEVEL 1 HEADER & PRIMARY CTA -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center space-x-2.5 rtl:space-x-reverse">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                            {{ patient.name_or_tag }}
                        </h1>
                        <StatusBadge :status="patient.status || 'active'" />
                        <span
                            v-if="currentCareSetting"
                            :class="careSettingBadgeClass"
                            class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                        >
                            {{ careSettingLabel }}
                        </span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-stone-100 text-stone-600 border border-stone-200">
                            Level 1 Profile
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ patient.species }} &bull; {{ patient.breed || 'Mixed Breed' }} &bull;
                        Owner: <strong class="text-stone-700">{{ patient.client?.name || 'Unknown' }}</strong>
                    </p>
                </div>

                <div class="flex items-center space-x-2.5 rtl:space-x-reverse self-start sm:self-auto">
                    <Link
                        :href="`/portal/patients/${patient.id}/edit`"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                    >
                        Edit Demographics
                    </Link>

                    <!-- PRIMARY CTA FOR LEVEL 1: CREATE NEW CASE -->
                    <Link
                        :href="`/portal/cases/create?patient_id=${patient.id}`"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Create New Case</span>
                    </Link>
                </div>
            </div>

            <!-- MEDICAL ALERT BANNER (High-Risk Allergies) -->
            <MedicalAlertBanner :allergies="patient.high_risk_allergies" />

            <!-- DEMOGRAPHICS & CLINICAL SUMMARY CARD -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs">
                <h3 class="text-xs font-bold uppercase tracking-wider text-stone-400 mb-4 pb-2 border-b border-stone-100">
                    Patient Demographics & Identification
                </h3>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                    <div>
                        <span class="text-stone-400 font-medium block">Species / Breed</span>
                        <span class="font-bold text-stone-800 text-sm mt-0.5 block">
                            {{ patient.species }}
                            <span v-if="patient.breed" class="text-xs font-normal text-stone-500">({{ patient.breed }})</span>
                        </span>
                    </div>

                    <div>
                        <span class="text-stone-400 font-medium block">Gender</span>
                        <span class="font-bold text-stone-800 text-sm mt-0.5 block capitalize">
                            {{ patient.gender?.replace('_', ' ') || 'Unknown' }}
                        </span>
                    </div>

                    <div>
                        <span class="text-stone-400 font-medium block">Current Weight</span>
                        <span class="font-bold text-stone-800 text-sm mt-0.5 block">
                            {{ patient.current_weight_kg ? `${patient.current_weight_kg} kg` : 'Not recorded' }}
                        </span>
                    </div>

                    <div>
                        <span class="text-stone-400 font-medium block">Microchip #</span>
                        <span class="font-mono text-stone-700 text-sm mt-0.5 block">
                            {{ patient.microchip_number || '—' }}
                        </span>
                    </div>
                </div>

                <div class="mt-4 pt-4 border-t border-stone-100 grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-stone-400 font-medium block">Owner / Client Information</span>
                        <span class="font-bold text-stone-900 block mt-0.5">{{ patient.client?.name || '—' }}</span>
                        <span class="text-stone-500 block">{{ patient.client?.phone || 'No phone' }} &bull; {{ patient.client?.email || 'No email' }}</span>
                    </div>

                    <div v-if="patient.notes">
                        <span class="text-stone-400 font-medium block">General Profile Notes</span>
                        <p class="text-stone-600 mt-0.5">{{ patient.notes }}</p>
                    </div>
                </div>
            </div>

            <!-- HORSE IDENTIFICATION FORM (Level 1 Patient Profile) -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-stone-100">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-stone-500">
                            {{ $t('Horse Identification Form') }}
                        </h3>
                        <p class="text-[11px] text-stone-400">
                            {{ $t('Passport, markings sheet, or identification certificate.') }}
                        </p>
                    </div>
                    <form @submit.prevent="uploadIdForm" class="flex items-center gap-2">
                        <input
                            ref="idFormInput"
                            type="file"
                            accept="image/*"
                            @change="onIdFormSelected"
                            class="text-xs text-stone-600 file:me-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100"
                        />
                        <button
                            v-if="idFormUpload.image"
                            type="submit"
                            :disabled="idFormUpload.processing"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50"
                        >
                            {{ $t('Upload') }}
                        </button>
                    </form>
                </div>

                <div v-if="identificationForms.length === 0" class="py-4 text-xs text-stone-400">
                    {{ $t('No identification form uploaded yet.') }}
                </div>
                <div v-else class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <a
                        v-for="img in identificationForms"
                        :key="img.id"
                        :href="img.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="block rounded-xl border border-stone-200 overflow-hidden bg-stone-50 hover:border-emerald-300 transition"
                    >
                        <img :src="img.url" :alt="img.title || $t('Horse Identification Form')" class="w-full h-36 object-cover" loading="lazy" />
                        <div class="p-2 text-xs font-semibold text-stone-700 truncate">{{ img.title || $t('Horse Identification Form') }}</div>
                    </a>
                </div>
            </div>

            <!-- LEVEL 1 EXCLUSIVE CONTENT: CLINICAL CASES ONLY -->
            <!-- (Strictly ZERO visits, ZERO SOAP notes, and ZERO media galleries allowed here!) -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">
                            Clinical Cases ({{ cases.length }})
                        </h2>
                        <p class="text-xs text-stone-500">
                            Medical problem umbrellas for this patient. Click a case to view its encounters timeline (Level 2).
                        </p>
                    </div>

                    <Link
                        :href="`/portal/cases/create?patient_id=${patient.id}`"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-3 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>New Case</span>
                    </Link>
                </div>

                <div v-if="cases.length === 0" class="py-12 text-center text-stone-500">
                    <svg class="w-10 h-10 mx-auto text-stone-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <p class="text-xs font-semibold">No clinical cases opened for this patient yet.</p>
                    <Link
                        :href="`/portal/cases/create?patient_id=${patient.id}`"
                        class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                    >
                        Create First Case
                    </Link>
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="c in cases"
                        :key="c.id"
                        class="p-4 rounded-xl border border-stone-200 bg-stone-50/40 hover:border-emerald-300 hover:bg-white transition flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 group"
                    >
                        <div class="space-y-1">
                            <div class="flex items-center space-x-2 rtl:space-x-reverse">
                                <TriageBadge :priority="c.priority" />
                                <span class="text-xs font-bold text-stone-900 font-mono">{{ c.case_number }}</span>
                                <span class="text-xs text-stone-400">&bull;</span>
                                <span class="text-xs font-semibold text-stone-600 uppercase">{{ c.case_type || 'Outpatient' }}</span>
                            </div>

                            <h4 class="text-sm font-bold text-stone-900 group-hover:text-emerald-700 transition">
                                {{ c.chief_complaint }}
                            </h4>

                            <div class="flex items-center space-x-3 rtl:space-x-reverse text-[11px] text-stone-500 pt-0.5">
                                <span v-if="c.provisional_diagnosis">
                                    Dx: <strong>{{ c.provisional_diagnosis }}</strong>
                                </span>
                                <span>
                                    Vet: <strong>{{ c.primary_veterinarian ? c.primary_veterinarian.name : 'Unassigned' }}</strong>
                                </span>
                                <span>
                                    Visits: <strong>{{ c.visits_count || (c.visits ? c.visits.length : 0) }}</strong>
                                </span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <span
                                v-if="(c.overdue_scheduled_doses_count || 0) > 0"
                                class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200"
                            >
                                {{ $t(':count overdue doses', { count: c.overdue_scheduled_doses_count }) }}
                            </span>
                            <span
                                v-else-if="(c.pending_scheduled_doses_count || 0) > 0"
                                class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                            >
                                {{ $t(':count pending doses', { count: c.pending_scheduled_doses_count }) }}
                            </span>
                            <StatusBadge :status="c.status" />
                            <Link
                                :href="`/portal/cases/${c.id}`"
                                class="px-3.5 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition"
                            >
                                Open Case (L2) &rarr;
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- LEVEL 1 PARALLEL TRACK: REPRODUCTIVE CASES (Female Patients) -->
            <div v-if="canShowReproductive" class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">
                            {{ $t('Reproductive Cases') }} ({{ reproductiveCases.length }})
                        </h2>
                        <p class="text-xs text-stone-500">
                            {{ $t('Breeding cycles, follicle tracking, and pregnancy monitoring for this patient.') }}
                        </p>
                    </div>

                    <Link
                        :href="`/portal/reproductive/create?patient_id=${patient.id}`"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-3 py-1.5 rounded-lg text-xs font-bold text-teal-800 bg-teal-50 hover:bg-teal-100 transition"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ $t('New Reproductive Case') }}</span>
                    </Link>
                </div>

                <div v-if="reproductiveCases.length === 0" class="py-10 text-center text-stone-500">
                    <p class="text-xs font-semibold">{{ $t('No reproductive cases recorded for this patient yet.') }}</p>
                    <Link
                        :href="`/portal/reproductive/create?patient_id=${patient.id}`"
                        class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                    >
                        {{ $t('New Reproductive Case') }}
                    </Link>
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="rc in reproductiveCases"
                        :key="rc.id"
                        class="p-4 rounded-xl border border-stone-200 bg-stone-50/40 hover:border-emerald-300 hover:bg-white transition flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 group"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold text-stone-900 font-mono">{{ rc.case_number }}</span>
                                <span class="text-xs text-stone-400">&bull;</span>
                                <span class="text-xs font-semibold text-teal-800 bg-teal-50 px-2 py-0.5 rounded-md">
                                    {{ $t(labelFor(CYCLE_TYPES, rc.cycle_type)) }}
                                </span>
                                <span
                                    v-if="rc.latest_pregnancy_status"
                                    class="text-[11px] font-bold px-2 py-0.5 rounded-md"
                                    :class="rc.latest_pregnancy_status === 'pregnant' ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-700'"
                                >
                                    {{ $t(labelFor(PREGNANCY_CHECKS, rc.latest_pregnancy_status)) }}
                                </span>
                            </div>

                            <h4 class="text-sm font-bold text-stone-900 group-hover:text-emerald-700 transition">
                                {{ rc.title || $t(labelFor(CYCLE_TYPES, rc.cycle_type)) }}
                            </h4>

                            <div class="flex flex-wrap items-center gap-3 text-[11px] text-stone-500 pt-0.5">
                                <span v-if="rc.sire_name">
                                    {{ $t('Sire / Stallion') }}: <strong>{{ rc.sire_name }}</strong>
                                </span>
                                <span v-if="rc.next_visit_date">
                                    {{ $t('Next Visit') }}: <strong>{{ rc.next_visit_date }}</strong>
                                </span>
                                <span>
                                    {{ $t('Visits') }}: <strong>{{ rc.visits_count ?? 0 }}</strong>
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center space-x-2 rtl:space-x-reverse shrink-0">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-stone-100 text-stone-700">
                                {{ $t(labelFor(CASE_STATUSES, rc.status)) }}
                            </span>
                            <Link
                                :href="`/portal/reproductive/${rc.id}`"
                                class="px-3.5 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition"
                            >
                                {{ $t('Open') }} &rarr;
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SALES INVOICES FOR THIS PATIENT -->
            <div v-if="salesInvoices.length > 0" class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-3">
                <div class="flex items-center justify-between border-b border-stone-100 pb-3">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Sales Invoices') }} ({{ salesInvoices.length }})
                    </h3>
                    <Link
                        v-if="canManageBilling"
                        :href="`/portal/sales/create?patient_id=${patient.id}`"
                        class="text-xs font-bold text-emerald-700 hover:underline"
                    >
                        + {{ $t('Create Invoice') }}
                    </Link>
                </div>
                <div class="divide-y divide-stone-100 text-xs">
                    <div
                        v-for="inv in salesInvoices"
                        :key="inv.id"
                        class="py-2.5 flex items-center justify-between gap-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <Link :href="`/portal/sales/${inv.id}`" class="font-mono font-bold text-emerald-700 hover:underline">
                                {{ inv.invoice_number }}
                            </Link>
                            <span v-if="inv.case_number" class="font-mono text-stone-500">({{ inv.case_number }})</span>
                            <span class="font-mono text-stone-500">{{ inv.invoice_date }}</span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="inv.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                            >
                                {{ inv.status === 'posted' ? $t('Posted') : $t('Draft') }}
                            </span>
                        </div>
                        <span class="font-mono font-bold text-stone-900">{{ inv.total_amount }}</span>
                    </div>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import TriageBadge from '@/Components/TriageBadge.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import MedicalAlertBanner from '@/Components/MedicalAlertBanner.vue';
import { CASE_STATUSES, CYCLE_TYPES, PREGNANCY_CHECKS, labelFor } from '@/utils/reproductiveOptions';

const props = defineProps({
    patient: {
        type: Object,
        required: true,
    },
    cases: {
        type: Array,
        default: () => [],
    },
    reproductiveCases: {
        type: Array,
        default: () => [],
    },
    canShowReproductive: {
        type: Boolean,
        default: false,
    },
    currentCareSetting: {
        type: String,
        default: null,
    },
    identificationForms: {
        type: Array,
        default: () => [],
    },
    salesInvoices: {
        type: Array,
        default: () => [],
    },
    canManageBilling: {
        type: Boolean,
        default: false,
    },
});

const idFormInput = ref(null);
const idFormUpload = useForm({
    image: null,
    title: '',
});

const onIdFormSelected = (event) => {
    const file = event.target.files?.[0];
    if (file) {
        idFormUpload.image = file;
    }
};

const uploadIdForm = () => {
    if (!idFormUpload.image) return;
    idFormUpload.post(`/portal/patients/${props.patient.id}/identification-form`, {
        preserveScroll: true,
        onSuccess: () => {
            idFormUpload.reset();
            if (idFormInput.value) {
                idFormInput.value.value = '';
            }
        },
    });
};

const careSettingLabel = computed(() => {
    switch (props.currentCareSetting) {
        case 'inpatient':
            return trans('Inpatient');
        case 'field_farm_visit':
            return trans('Field Farm Visit');
        case 'outpatient':
            return trans('Outpatient');
        default:
            return '';
    }
});

const careSettingBadgeClass = computed(() => {
    switch (props.currentCareSetting) {
        case 'inpatient':
            return 'bg-amber-50 text-amber-800 border-amber-200';
        case 'field_farm_visit':
            return 'bg-sky-50 text-sky-800 border-sky-200';
        default:
            return 'bg-emerald-50 text-emerald-800 border-emerald-200';
    }
});
</script>
