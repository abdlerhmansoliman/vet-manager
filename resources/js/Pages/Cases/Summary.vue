<template>
    <ClinicLayout :title="$t('Full Case Flowsheet: :number', { number: cCase.case_number || '' })">
        <div class="space-y-6">
            <!-- HEADER & EXPORT PDF CTA -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <Link
                            :href="`/portal/cases/${cCase.id}`"
                            class="text-xs font-semibold text-emerald-700 hover:underline"
                        >
                            <span class="inline-block rtl:rotate-180">&larr;</span> {{ $t('Back to Case') }} ({{ cCase.case_number }})
                        </Link>
                        <span class="text-stone-300">/</span>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                            {{ $t('Full Case Flowsheet') }}
                        </h1>
                        <TriageBadge :priority="cCase.priority || 'routine'" />
                        <StatusBadge :status="cCase.status || 'open'" />
                    </div>
                    <p class="text-xs sm:text-sm text-stone-500 mt-1">
                        {{ patient.name_or_tag }} ({{ $t(patient.species || 'Unknown') }})
                        <template v-if="client"> &bull; {{ $t('Owner:') }} <strong>{{ client.name }}</strong></template>
                        &bull; {{ $t('Total Visits:') }} <strong>{{ visitsTimeline.length }}</strong>
                    </p>
                </div>

                <div class="flex items-center gap-2.5 self-start sm:self-auto">
                    <a
                        :href="`/portal/cases/${cCase.id}/summary/pdf?download=1`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>{{ $t('Export PDF') }}</span>
                    </a>
                </div>
            </div>

            <!-- 1. VITALS FLOWSHEET (STICKY METRIC COLUMN + STICKY DATE HEADER) -->
            <section class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">
                            {{ $t('Vitals Flowsheet') }} ({{ flowsheetColumns.length }})
                        </h2>
                        <p class="text-xs text-stone-500">
                            {{ $t('Complete chronological vital signs across all visits and checks without merging.') }}
                        </p>
                    </div>
                </div>

                <div v-if="flowsheetColumns.length === 0" class="py-10 text-center text-xs text-stone-500">
                    {{ $t('No visits or vitals recorded for this case yet.') }}
                </div>

                <div v-else class="overflow-auto max-h-[520px] rounded-xl border border-stone-200">
                    <table class="min-w-full border-collapse text-sm">
                        <thead>
                            <tr>
                                <th class="sticky top-0 start-0 z-30 bg-stone-100 text-start font-bold text-stone-800 px-4 py-3 border-b border-e border-stone-200 min-w-[170px]">
                                    {{ $t('Vital Metric') }}
                                </th>
                                <th
                                    v-for="col in flowsheetColumns"
                                    :key="col.column_key"
                                    class="sticky top-0 z-20 bg-emerald-50/95 text-start font-semibold text-emerald-950 px-3.5 py-2.5 border-b border-e border-stone-200 min-w-[155px]"
                                >
                                    <div class="font-bold text-stone-900 truncate max-w-[160px]">{{ col.visit_title }}</div>
                                    <div class="text-xs text-emerald-800 tabular-nums mt-0.5">
                                        {{ formatDateTime(col.recorded_at) }}
                                    </div>
                                    <div v-if="col.vet_name" class="text-xs text-stone-500 truncate max-w-[160px]">
                                        {{ col.vet_name }}
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="metric in flowsheetMetrics" :key="metric.key" class="hover:bg-stone-50/70">
                                <td class="sticky start-0 z-10 bg-stone-50 font-bold text-stone-800 px-4 py-3 border-e border-stone-200">
                                    <span>{{ $t(metric.label) }}</span>
                                    <span v-if="metric.unit" class="text-xs font-normal text-stone-500 ms-1">({{ metric.unit }})</span>
                                </td>
                                <td
                                    v-for="col in flowsheetColumns"
                                    :key="`${metric.key}-${col.column_key}`"
                                    class="px-3.5 py-3 border-e border-stone-100 tabular-nums font-medium text-stone-800"
                                >
                                    {{ formatFlowsheetValue(metric.key, col.vitals?.[metric.key]) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- 2. MEDICATIONS & DOSES LOG -->
            <section class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="pb-3 border-b border-stone-100">
                    <h2 class="text-base font-bold text-stone-900">
                        {{ $t('Medications & Doses Log') }} ({{ medicationsLog.length }})
                    </h2>
                    <p class="text-xs text-stone-500">
                        {{ $t('All medications and doses administered across every visit in this case.') }}
                    </p>
                </div>

                <div v-if="medicationsLog.length === 0" class="py-10 text-center text-xs text-stone-500">
                    {{ $t('No medications administered for this case yet.') }}
                </div>

                <div v-else class="overflow-x-auto rounded-xl border border-stone-200">
                    <table class="min-w-full divide-y divide-stone-200 text-sm">
                        <thead class="bg-stone-50 text-stone-700">
                            <tr>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Date & Time') }}</th>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Visit') }}</th>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Medication') }}</th>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Dose') }}</th>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Route') }}</th>
                                <th class="px-4 py-2.5 text-start font-bold">{{ $t('Administered By') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 bg-white">
                            <tr v-for="dose in medicationsLog" :key="dose.id" class="hover:bg-stone-50/70">
                                <td class="px-4 py-2.5 tabular-nums text-stone-600">{{ formatDateTime(dose.administered_at) }}</td>
                                <td class="px-4 py-2.5 text-stone-800 font-medium">{{ dose.visit_title }}</td>
                                <td class="px-4 py-2.5 font-bold text-stone-900">{{ dose.product_name }}</td>
                                <td class="px-4 py-2.5 tabular-nums text-emerald-800 font-semibold">{{ dose.dose_amount }} {{ dose.base_unit }}</td>
                                <td class="px-4 py-2.5 text-stone-600">{{ dose.route || '—' }}</td>
                                <td class="px-4 py-2.5 text-stone-600">{{ dose.administered_by || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- 3. VISUAL PROGRESS GALLERY (MEDIA TIMELINE) -->
            <section class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="pb-3 border-b border-stone-100">
                    <h2 class="text-base font-bold text-stone-900">
                        {{ $t('Visual Progress Gallery') }} ({{ mediaTimeline.length }})
                    </h2>
                    <p class="text-xs text-stone-500">
                        {{ $t('Chronological diagnostic images, radiographs, and wound progression photos.') }}
                    </p>
                </div>

                <div v-if="mediaTimeline.length === 0" class="py-10 text-center text-xs text-stone-500">
                    {{ $t('No diagnostic images recorded for this case yet.') }}
                </div>

                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <a
                        v-for="media in mediaTimeline"
                        :key="media.id"
                        :href="media.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="group block rounded-xl border border-stone-200 overflow-hidden bg-stone-50 hover:border-emerald-300 transition"
                    >
                        <div class="aspect-video bg-stone-200 overflow-hidden">
                            <img
                                :src="media.url"
                                :alt="media.title || $t('Diagnostic Image')"
                                class="w-full h-full object-cover group-hover:scale-105 transition duration-200"
                                loading="lazy"
                            />
                        </div>
                        <div class="p-3 space-y-1">
                            <div class="text-xs font-bold text-stone-900 truncate">{{ media.title || $t('Diagnostic Image') }}</div>
                            <div class="text-[11px] text-stone-500 flex items-center justify-between gap-2">
                                <span class="truncate">{{ media.visit_title }}</span>
                                <span class="font-mono shrink-0">{{ formatDateTime(media.visit_date) }}</span>
                            </div>
                        </div>
                    </a>
                </div>
            </section>

            <!-- 4. CHRONOLOGICAL VISITS TIMELINE -->
            <section class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="pb-3 border-b border-stone-100">
                    <h2 class="text-base font-bold text-stone-900">
                        {{ $t('Chronological Visits Timeline') }} ({{ visitsTimeline.length }})
                    </h2>
                    <p class="text-xs text-stone-500">
                        {{ $t('Every visit from first encounter to latest check with full SOAP notes and clinician details.') }}
                    </p>
                </div>

                <div v-if="visitsTimeline.length === 0" class="py-10 text-center text-xs text-stone-500">
                    {{ $t('No visits recorded for this case yet.') }}
                </div>

                <div v-else class="space-y-4">
                    <div
                        v-for="(visit, idx) in visitsTimeline"
                        :key="visit.id"
                        class="p-4 rounded-xl border border-stone-200 bg-stone-50/50 space-y-3"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-2 border-b border-stone-200/70">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-100 text-emerald-800 font-mono">
                                    #{{ idx + 1 }}
                                </span>
                                <Link
                                    :href="`/portal/visits/${visit.id}`"
                                    class="text-sm font-bold text-stone-900 hover:text-emerald-700 hover:underline"
                                >
                                    {{ visit.title }}
                                </Link>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase bg-stone-200 text-stone-700">
                                    {{ formatVisitType(visit.visit_type) }}
                                </span>
                                <span
                                    v-if="visit.is_signed"
                                    class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-teal-100 text-teal-800"
                                >
                                    {{ $t('Signed') }}
                                </span>
                            </div>
                            <div class="text-xs text-stone-500 font-mono">
                                {{ formatDateTime(visit.visit_date) }}
                            </div>
                        </div>

                        <div class="text-xs text-stone-600 flex flex-wrap gap-x-4 gap-y-1">
                            <span>
                                <strong>{{ $t('Doctors:') }}</strong>
                                {{ visit.veterinarians?.length ? visit.veterinarians.join(', ') : '—' }}
                            </span>
                            <span v-if="visit.reason_for_visit">
                                <strong>{{ $t('Reason:') }}</strong> {{ visit.reason_for_visit }}
                            </span>
                        </div>

                        <div v-if="visit.progress_notes?.length" class="space-y-2.5">
                            <div
                                v-for="note in visit.progress_notes"
                                :key="note.id"
                                class="p-3 rounded-lg bg-white border border-stone-200 text-xs space-y-1.5"
                            >
                                <div class="flex items-center justify-between text-[11px] text-stone-500">
                                    <span class="font-semibold text-stone-700">
                                        {{ $t('SOAP Check') }} &bull; {{ note.vet_name || $t('Attending Clinician') }}
                                    </span>
                                    <span class="font-mono">{{ formatDateTime(note.created_at) }}</span>
                                </div>
                                <div v-if="note.subjective_notes"><strong class="text-stone-700">{{ $t('History (Subjective)') }}:</strong> {{ note.subjective_notes }}</div>
                                <div v-if="note.objective_notes"><strong class="text-stone-700">{{ $t('Notes (Objective)') }}:</strong> {{ note.objective_notes }}</div>
                                <div v-if="note.assessment_notes"><strong class="text-stone-700">{{ $t('Diagnosis (Assessment)') }}:</strong> {{ note.assessment_notes }}</div>
                                <div v-if="note.plan_notes"><strong class="text-stone-700">{{ $t('Treatment Plan') }}:</strong> {{ note.plan_notes }}</div>
                                <div v-if="note.exam_findings" class="pt-1.5 flex flex-wrap gap-1.5">
                                    <span v-if="note.exam_findings?.respiratory?.check" class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[11px]">
                                        {{ $t('Respiratory Check') }}: {{ formatExamOption(note.exam_findings.respiratory.check) }}
                                    </span>
                                    <span v-if="note.exam_findings?.gastrointestinal?.gut_sounds" class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[11px]">
                                        {{ $t('Gut Sounds') }}: {{ formatExamOption(note.exam_findings.gastrointestinal.gut_sounds) }}
                                    </span>
                                    <span v-if="note.exam_findings?.gastrointestinal?.digestive_disorder && note.exam_findings.gastrointestinal.digestive_disorder !== 'none'" class="px-2 py-0.5 rounded bg-rose-50 text-rose-800 border border-rose-200 text-[11px]">
                                        {{ $t('Digestive Disorder') }}: {{ formatExamOption(note.exam_findings.gastrointestinal.digestive_disorder) }}
                                    </span>
                                    <span v-if="note.exam_findings?.musculoskeletal?.movement" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-[11px]">
                                        {{ $t('Movement') }}: {{ formatExamOption(note.exam_findings.musculoskeletal.movement) }}
                                    </span>
                                    <span v-if="note.exam_findings?.musculoskeletal?.lameness_degree" class="px-2 py-0.5 rounded bg-purple-50 text-purple-800 border border-purple-200 text-[11px]">
                                        {{ $t('Degree of Lameness (AAEP)') }}: {{ note.exam_findings.musculoskeletal.lameness_degree }}
                                    </span>
                                    <span v-if="note.exam_findings?.musculoskeletal?.lame_on?.length" class="px-2 py-0.5 rounded bg-stone-100 text-stone-800 border border-stone-200 text-[11px] font-mono">
                                        {{ $t('Lame On') }}: {{ note.exam_findings.musculoskeletal.lame_on.join(', ') }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import TriageBadge from '@/Components/TriageBadge.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    summary: { type: Object, required: true },
});

const cCase = computed(() => props.summary.case || {});
const patient = computed(() => props.summary.patient || {});
const client = computed(() => props.summary.client || null);
const flowsheetColumns = computed(() => props.summary.vitals_flowsheet?.columns || []);
const flowsheetMetrics = computed(() => props.summary.vitals_flowsheet?.metrics || []);
const medicationsLog = computed(() => props.summary.medications_log || []);
const mediaTimeline = computed(() => props.summary.media_timeline || []);
const visitsTimeline = computed(() => props.summary.visits_timeline || []);

const examOptionLabels = {
    pink_moist: 'Pink & Moist',
    pale: 'Pale',
    congested: 'Congested / Red',
    toxic_line: 'Toxic Line',
    icteric: 'Icteric',
    cyanotic: 'Cyanotic',
    bar: 'BAR (Bright & Alert)',
    qar: 'QAR (Quiet)',
    depressed: 'Depressed',
    obtunded: 'Obtunded',
    anxious: 'Anxious / Colicky',
    normal: 'Normal',
    reduced: 'Reduced',
    anorexic: 'Anorexic / Off Feed',
    harsh_lung: 'Harsh Lung Sounds',
    wheezes: 'Wheezes',
    crackles: 'Crackles',
    nasal_discharge: 'Nasal Discharge',
    cough: 'Cough',
    hyperactive: 'Hyperactive',
    absent: 'Absent',
    none: 'None',
    colic: 'Colic',
    impaction: 'Impaction',
    gas_tympany: 'Gas / Tympany',
    diarrhea: 'Diarrhea',
    reflux: 'Gastric Reflux',
    sound: 'Sound',
    stiff: 'Stiff',
    reluctant: 'Reluctant to Move',
    ataxic: 'Ataxic',
};

const formatExamOption = (val) => {
    if (val === null || val === undefined || val === '') return '—';
    const key = String(val);
    return examOptionLabels[key] ? trans(examOptionLabels[key]) : key.replace(/_/g, ' ');
};

const formatFlowsheetValue = (metricKey, val) => {
    if (val === null || val === undefined || val === '') return '—';
    if (['mucous_membrane', 'general_attitude', 'appetite'].includes(metricKey)) {
        return formatExamOption(val);
    }
    return val;
};

const formatVisitType = (type) => {
    const map = {
        outpatient: trans('Outpatient'),
        inpatient: trans('Inpatient'),
        follow_up: trans('Follow Up'),
        consultation: trans('Consultation'),
        emergency: trans('Emergency'),
        surgery: trans('Surgery'),
        field_farm_visit: trans('Field Farm Visit'),
        case_note: trans('General Case Check'),
    };
    return map[type] || (type ? String(type).replace(/_/g, ' ') : '—');
};

const formatDateTime = (iso) => {
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleString(undefined, {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
};
</script>
