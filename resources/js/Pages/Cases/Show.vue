<template>
    <ClinicLayout :title="$t('Case: :number', { number: cCase.case_number || '' })">
        <div class="space-y-6">
            <!-- LEVEL 2 HEADER & PRIMARY CTA -->
            <div class="space-y-3">
                <!-- Top Breadcrumb Row -->
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <Link
                        :href="`/portal/patients/${patient.id}`"
                        class="inline-flex items-center gap-1 whitespace-nowrap font-semibold text-emerald-700 hover:underline"
                    >
                        <span class="inline-block rtl:rotate-180">&larr;</span>
                        <span>{{ patient.name_or_tag }}</span>
                    </Link>
                    <span class="text-stone-300">/</span>
                    <span class="whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                        {{ $t('Level 2 Case') }}
                    </span>
                </div>

                <!-- Main Title + Action Bar -->
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight font-mono whitespace-nowrap">
                                {{ cCase.case_number }}
                            </h1>
                            <TriageBadge :priority="cCase.priority || 'routine'" />
                            <StatusBadge :status="cCase.status || 'open'" />
                            <span
                                v-if="unbilledItemsCount > 0"
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                            >
                                {{ unbilledItemsCount }} {{ $t('unbilled') }}
                            </span>
                            <span
                                v-else-if="salesInvoices.length > 0"
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                            >
                                {{ $t('Fully Billed') }}
                            </span>
                        </div>

                        <p class="text-xs sm:text-sm text-stone-500">
                            {{ $t('Problem umbrella for') }} <strong>{{ patient.name_or_tag }}</strong> ({{ $t(patient.species || 'Unknown') }}) &bull;
                            {{ $t('Attending:') }} <strong>{{ cCase.primary_veterinarian?.name || $t('Unassigned') }}</strong>
                            <template v-if="cCase.assigned_veterinarians && cCase.assigned_veterinarians.length">
                                &bull; {{ $t('Additional Doctors:') }}
                                <strong>{{ cCase.assigned_veterinarians.map((v) => v.name).join(', ') }}</strong>
                            </template>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <Link
                            :href="`/portal/cases/${cCase.id}/summary`"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 shadow-2xs transition active:scale-95"
                        >
                            <svg class="w-4 h-4 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>{{ $t('Full Case Flowsheet') }}</span>
                        </Link>

                        <a
                            :href="`/portal/cases/${cCase.id}/pdf`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap px-3.5 py-2 rounded-xl text-xs font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                        >
                            <svg class="w-4 h-4 shrink-0 text-stone-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>{{ $t('Export PDF') }}</span>
                        </a>

                        <Link
                            v-if="canEditCase"
                            :href="`/portal/cases/${cCase.id}/edit`"
                            class="whitespace-nowrap px-3.5 py-2 rounded-xl text-xs font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                        >
                            {{ $t('Edit Case & Diagnoses') }}
                        </Link>

                        <Link
                            v-if="canManageBilling"
                            :href="`/portal/sales/create?case_id=${cCase.id}`"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap px-3.5 py-2 rounded-xl text-xs font-bold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-200 shadow-2xs transition active:scale-95"
                        >
                            <span>{{ unbilledItemsCount > 0 ? `${$t('Bill Case')} (${unbilledItemsCount})` : $t('Create Invoice') }}</span>
                        </Link>

                        <!-- PRIMARY CTA FOR LEVEL 2: START NEW VISIT -->
                        <Link
                            v-if="canCreateVisit"
                            :href="`/portal/visits/create?case_id=${cCase.id}`"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap px-4 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>{{ $t('Start New Visit') }}</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- PATIENT ALLERGY WARNING (Inherited from Level 1) -->
            <MedicalAlertBanner :allergies="patient.high_risk_allergies" />

            <!-- CASE SUMMARY & DIAGNOSTIC UMBRELLA CARD -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-stone-400">
                        {{ $t('Case Medical Summary & Diagnostic Findings') }}
                    </h3>
                    <span class="text-xs text-stone-500">
                        {{ $t('Encounter Type:') }} <strong class="uppercase text-stone-700">{{ formatCaseType(cCase.case_type) }}</strong>
                    </span>
                </div>

                <div class="space-y-2">
                    <span class="text-xs font-bold text-stone-700 block">{{ $t('Chief Complaint:') }}</span>
                    <p class="text-xs sm:text-sm text-stone-800 bg-stone-50/70 p-3 rounded-xl border border-stone-200/60">
                        {{ cCase.chief_complaint }}
                    </p>
                </div>

                <!-- CASE NOTE / HANDOVER INSTRUCTIONS CALLOUT -->
                <div
                    v-if="cCase.notes"
                    class="p-4 rounded-xl bg-amber-50/80 border border-amber-300/80 flex items-start gap-3"
                >
                    <svg class="w-5 h-5 text-amber-700 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                    <div class="min-w-0 space-y-1">
                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-900 block">
                            {{ $t('Case Note / Handover Instructions') }}
                        </span>
                        <p class="text-xs sm:text-sm text-stone-800 whitespace-pre-line leading-relaxed">
                            {{ cCase.notes }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                    <div class="p-3.5 rounded-xl bg-amber-50/50 border border-amber-200/80">
                        <span class="text-[11px] font-bold uppercase text-amber-800 block">{{ $t('Provisional Diagnosis') }}</span>
                        <p class="text-xs sm:text-sm font-semibold text-stone-900 mt-1">
                            {{ cCase.provisional_diagnosis || $t('Differential diagnosis pending diagnostic workup.') }}
                        </p>
                    </div>

                    <div class="p-3.5 rounded-xl bg-emerald-50/50 border border-emerald-200/80">
                        <span class="text-[11px] font-bold uppercase text-emerald-800 block">{{ $t('Final Confirmed Diagnosis') }}</span>
                        <p class="text-xs sm:text-sm font-semibold text-stone-900 mt-1">
                            {{ cCase.final_diagnosis || $t('Not yet finalized by attending clinician.') }}
                        </p>
                    </div>
                </div>

                <!-- Structured Diagnoses Log -->
                <div v-if="diagnoses.length > 0" class="pt-3 border-t border-stone-100">
                    <span class="text-xs font-bold text-stone-700 block mb-2">{{ $t('Diagnostic Problem List:') }}</span>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="d in diagnoses"
                            :key="d.id"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-stone-100 text-stone-800 border border-stone-200 flex items-center space-x-1.5 rtl:space-x-reverse"
                        >
                            <span>{{ d.diagnosis || d.diagnosis_name }}</span>
                            <span class="text-[10px] text-stone-500 font-normal">({{ getDiagnosisStatusLabel(d.status) }})</span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- LEVEL 2 TABS: VISITS TIMELINE & MEDICATION SCHEDULE -->
            <div class="flex flex-wrap items-center gap-2 border-b border-stone-200 pb-1">
                <button
                    type="button"
                    @click="activeTab = 'visits'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2"
                    :class="activeTab === 'visits' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-white text-stone-600 hover:bg-stone-100 border border-stone-200'"
                >
                    <span>{{ $t('Encounters Timeline') }}</span>
                    <span
                        class="px-1.5 py-0.5 rounded-md text-[10px] font-mono"
                        :class="activeTab === 'visits' ? 'bg-white/20 text-white' : 'bg-stone-100 text-stone-700'"
                    >
                        {{ visits.length }}
                    </span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'medications'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2"
                    :class="activeTab === 'medications' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-white text-stone-600 hover:bg-stone-100 border border-stone-200'"
                >
                    <span>{{ $t('Medication Schedule') }}</span>
                    <span
                        v-if="pendingDosesCount > 0"
                        class="px-1.5 py-0.5 rounded-md text-[10px] font-mono font-extrabold"
                        :class="overdueDosesCount > 0 ? 'bg-rose-500 text-white' : (activeTab === 'medications' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800')"
                    >
                        {{ pendingDosesCount }}
                    </span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'care_plan'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2"
                    :class="activeTab === 'care_plan' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-white text-stone-600 hover:bg-stone-100 border border-stone-200'"
                >
                    <span>{{ $t('Care Plan') }}</span>
                    <span
                        v-if="pendingCareTasksCount > 0"
                        class="px-1.5 py-0.5 rounded-md text-[10px] font-mono font-extrabold"
                        :class="activeTab === 'care_plan' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800'"
                    >
                        {{ pendingCareTasksCount }}
                    </span>
                </button>
            </div>

            <!-- LEVEL 2 EXCLUSIVE CONTENT: VISITS TIMELINE AS COMPACT TILES -->
            <!-- (Strictly ZERO media galleries allowed here! Media is strictly Level 3) -->
            <div v-show="activeTab === 'visits'" class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">
                            {{ $t('Encounters Timeline') }} ({{ visits.length }})
                        </h2>
                        <p class="text-xs text-stone-500">
                            {{ $t('Chronological visits belonging to this case. Open a visit for SOAP exam, medication dosing, and diagnostic media.') }}
                        </p>
                    </div>

                    <Link
                        v-if="canCreateVisit"
                        :href="`/portal/visits/create?case_id=${cCase.id}`"
                        class="inline-flex items-center space-x-1.5 rtl:space-x-reverse px-3 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ $t('New Visit') }}</span>
                    </Link>
                </div>

                <div v-if="visits.length === 0" class="py-12 text-center text-stone-500">
                    <svg class="w-10 h-10 mx-auto text-stone-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <p class="text-xs font-semibold">{{ $t('No visits recorded for this case yet.') }}</p>
                    <Link
                        v-if="canCreateVisit"
                        :href="`/portal/visits/create?case_id=${cCase.id}`"
                        class="mt-3 inline-block px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                    >
                        {{ $t('Start First Visit (Level 3)') }}
                    </Link>
                </div>

                <div v-else class="space-y-3">
                    <VisitCard v-for="visit in visits" :key="visit.id" :visit="visit" />
                </div>
            </div>

            <!-- LEVEL 2 MEDICATION SCHEDULE TAB -->
            <MedicationSchedulePanel
                v-show="activeTab === 'medications'"
                :case-id="cCase.id"
                :medication-orders="medicationOrders"
                :single-doses="singleDoses"
                :active-patient-medications="activePatientMedications"
                :products="products"
                :open-visits="openVisits"
                :can-prescribe-medication="canPrescribeMedication"
            />

            <!-- LEVEL 2 CARE PLAN TAB -->
            <div v-show="activeTab === 'care_plan'" class="bg-white rounded-2xl border border-stone-200 p-6 shadow-2xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">{{ $t('Scheduled Care & Follow-up Tasks') }}</h2>
                        <p class="text-xs text-stone-500 mt-0.5">{{ $t('Procedures and rechecks scheduled for this clinical case.') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Link
                            href="/portal/clinical-plan"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 transition"
                        >
                            {{ $t('Open Full Clinical Plan') }}
                        </Link>
                        <button
                            v-if="canEditCase"
                            type="button"
                            @click="isCareTaskModalOpen = true"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                        >
                            + {{ $t('Schedule Care Task') }}
                        </button>
                    </div>
                </div>

                <div v-if="careTasks.length === 0" class="py-10 text-center text-xs text-stone-500">
                    {{ $t('No care tasks scheduled for this case yet.') }}
                </div>
                <div v-else class="divide-y divide-stone-100">
                    <div
                        v-for="task in careTasks"
                        :key="task.id"
                        class="py-3 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 text-xs"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-stone-900">{{ task.title }}</span>
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-stone-100 text-stone-700">
                                    {{ categoryLabel(task.category) }}
                                </span>
                                <span class="font-mono text-stone-600">{{ task.due_date }}</span>
                                <span v-if="task.due_time" class="font-mono text-stone-500">{{ task.due_time }}</span>
                                <span
                                    class="px-2 py-0.5 rounded font-mono font-bold"
                                    :class="Number(task.unit_price) > 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-stone-100 text-stone-700'"
                                >
                                    {{ Number(task.unit_price) > 0 ? `${task.unit_price} ${currency}` : $t('Free / Included') }}
                                </span>
                                <span v-if="task.total_occurrences > 1" class="text-[11px] font-mono text-stone-500">
                                    ({{ task.sequence_number }}/{{ task.total_occurrences }})
                                </span>
                                <span
                                    class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                                    :class="statusBadge(task.status)"
                                >
                                    {{ statusLabel(task.status) }}
                                </span>
                            </div>
                            <p v-if="task.assigned_to_name || task.notes || task.completion_notes || task.skip_reason" class="text-stone-500">
                                <span v-if="task.assigned_to_name">{{ task.assigned_to_name }}</span>
                                <span v-if="task.notes">{{ task.assigned_to_name ? ' • ' : '' }}{{ task.notes }}</span>
                                <span v-if="task.completion_notes" class="text-emerald-700">{{ (task.assigned_to_name || task.notes) ? ' • ' : '' }}{{ task.completion_notes }}</span>
                                <span v-if="task.skip_reason" class="text-stone-500">{{ (task.assigned_to_name || task.notes) ? ' • ' : '' }}{{ $t('Skipped:') }} {{ task.skip_reason }}</span>
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 self-start lg:self-auto">
                            <Link
                                v-if="task.linked_visit_id"
                                :href="`/portal/visits/${task.linked_visit_id}`"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 hover:bg-teal-100 transition"
                            >
                                {{ $t('Open Linked Visit') }}
                            </Link>

                            <template v-if="task.status === 'pending' && canManageCareTask(task)">
                                <button
                                    type="button"
                                    @click="completingTask = task"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                                >
                                    {{ $t('Complete') }}
                                </button>
                                <button
                                    type="button"
                                    @click="reschedulingTask = task"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 transition"
                                >
                                    {{ $t('Reschedule') }}
                                </button>
                                <button
                                    type="button"
                                    @click="skippingTask = task"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-stone-700 bg-white border border-stone-200 hover:bg-stone-50 transition"
                                >
                                    {{ $t('Skip') }}
                                </button>
                                <button
                                    v-if="task.recurrence_group_id"
                                    type="button"
                                    @click="cancelSeries(task)"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition"
                                >
                                    {{ $t('Cancel Series') }}
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SALES INVOICES FOR THIS CASE -->
            <div v-if="salesInvoices.length > 0" class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-3">
                <div class="flex items-center justify-between border-b border-stone-100 pb-3">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-stone-700">
                        {{ $t('Sales Invoices') }} ({{ salesInvoices.length }})
                    </h3>
                    <Link
                        v-if="canManageBilling"
                        :href="`/portal/sales/create?case_id=${cCase.id}`"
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
                            <span class="font-mono text-stone-500">{{ inv.invoice_date }}</span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="inv.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                            >
                                {{ inv.status === 'posted' ? $t('Posted') : $t('Draft') }}
                            </span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="inv.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : inv.payment_status === 'partial' ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-600'"
                            >
                                {{ inv.payment_status === 'paid' ? $t('Paid') : inv.payment_status === 'partial' ? $t('Partial') : $t('Unpaid') }}
                            </span>
                        </div>
                        <span class="font-mono font-bold text-stone-900">{{ inv.total_amount }} {{ currency }}</span>
                    </div>
                </div>
            </div>

            <CareTaskModal
                :show="isCareTaskModalOpen"
                :fixed-case-id="cCase.id"
                :clinic-services="clinicServices"
                :clinic-staff="clinicStaff"
                :currency="currency"
                @close="isCareTaskModalOpen = false"
            />

            <CareTaskActionModals
                :completing-task="completingTask"
                :rescheduling-task="reschedulingTask"
                :skipping-task="skippingTask"
                :currency="currency"
                @close-complete="completingTask = null"
                @close-reschedule="reschedulingTask = null"
                @close-skip="skippingTask = null"
            />
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import TriageBadge from '@/Components/TriageBadge.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import VisitCard from '@/Components/VisitCard.vue';
import MedicalAlertBanner from '@/Components/MedicalAlertBanner.vue';
import MedicationSchedulePanel from '@/Components/MedicationSchedulePanel.vue';
import CareTaskModal from '@/Components/CareTaskModal.vue';
import CareTaskActionModals from '@/Components/CareTaskActionModals.vue';

const props = defineProps({
    case: {
        type: Object,
        default: () => null,
    },
    clinicalCase: {
        type: Object,
        default: () => null,
    },
    patient: {
        type: Object,
        required: true,
    },
    visits: {
        type: Array,
        default: () => [],
    },
    diagnoses: {
        type: Array,
        default: () => [],
    },
    medicationOrders: {
        type: Array,
        default: () => [],
    },
    singleDoses: {
        type: Array,
        default: () => [],
    },
    careTasks: {
        type: Array,
        default: () => [],
    },
    clinicServices: {
        type: Array,
        default: () => [],
    },
    clinicStaff: {
        type: Array,
        default: () => [],
    },
    unbilledItemsCount: {
        type: Number,
        default: 0,
    },
    salesInvoices: {
        type: Array,
        default: () => [],
    },
    canManageBilling: {
        type: Boolean,
        default: false,
    },
    currency: {
        type: String,
        default: 'USD',
    },
    activePatientMedications: {
        type: Array,
        default: () => [],
    },
    products: {
        type: Array,
        default: () => [],
    },
    canEditCase: {
        type: Boolean,
        default: true,
    },
    canCreateVisit: {
        type: Boolean,
        default: true,
    },
    canPrescribeMedication: {
        type: Boolean,
        default: false,
    },
    canAssignDoctor: {
        type: Boolean,
        default: false,
    },
    initialTab: {
        type: String,
        default: 'visits',
    },
});

const page = usePage();
const cCase = computed(() => props.clinicalCase || props.case || {});
const activeTab = ref(props.initialTab || 'visits');
watch(
    () => props.initialTab,
    (val) => {
        if (val) {
            activeTab.value = val;
        }
    }
);
const isCareTaskModalOpen = ref(false);
const completingTask = ref(null);
const reschedulingTask = ref(null);
const skippingTask = ref(null);
const currentUserId = computed(() => page.props.auth?.user?.id || null);
const openVisits = computed(() => props.visits.filter((v) => !v.is_signed));
const pendingDosesCount = computed(() => props.medicationOrders.reduce((sum, o) => sum + (Number(o.pending_count) || 0), 0));
const overdueDosesCount = computed(() => props.medicationOrders.reduce((sum, o) => sum + (Number(o.overdue_count) || 0), 0));
const pendingCareTasksCount = computed(() => props.careTasks.filter((t) => t.status === 'pending').length);

const canManageCareTask = (task) => {
    if (props.canEditCase) return true;
    return Boolean(task.assigned_to_user_id && currentUserId.value && String(task.assigned_to_user_id) === String(currentUserId.value));
};

const cancelSeries = (task) => {
    router.post(`/portal/care-tasks/${task.id}/cancel-series`, {}, { preserveScroll: true, preserveState: true });
};

const CARE_CATEGORY_MAP = {
    wound_care: 'Wound Care / Dressing',
    clinical_check: 'Clinical Check',
    follow_up: 'Follow-up Exam',
    surgery: 'Surgery / Suturing',
    suture_removal: 'Suture Removal',
    lab_sample: 'Lab Sample',
    imaging: 'Ultrasound / Imaging',
    vaccination: 'Vaccination',
    other: 'Other',
};

const categoryLabel = (cat) => (CARE_CATEGORY_MAP[cat] ? trans(CARE_CATEGORY_MAP[cat]) : cat);

const statusBadge = (status) => {
    if (status === 'completed') return 'bg-emerald-100 text-emerald-800';
    if (status === 'skipped') return 'bg-stone-200 text-stone-700';
    if (status === 'cancelled') return 'bg-stone-100 text-stone-400 line-through';
    return 'bg-amber-100 text-amber-800';
};

const statusLabel = (status) => {
    if (status === 'completed') return trans('Completed');
    if (status === 'skipped') return trans('Skipped');
    if (status === 'cancelled') return trans('Cancelled');
    return trans('Pending');
};

const CASE_TYPE_MAP = {
    outpatient: 'Outpatient',
    inpatient: 'Inpatient / Hospitalized',
    field_farm_visit: 'Field / Farm Visit',
};

const formatCaseType = (type) => {
    if (!type) return trans('Outpatient');
    const normalized = String(type).toLowerCase();
    return CASE_TYPE_MAP[normalized] ? trans(CASE_TYPE_MAP[normalized]) : trans(type);
};

const DIAGNOSIS_STATUS_MAP = {
    active: 'Active',
    provisional: 'Provisional',
    confirmed: 'Confirmed',
    differential: 'Differential',
    resolved: 'Resolved',
    rule_out: 'Rule Out',
    chronic: 'Chronic',
};

const getDiagnosisStatusLabel = (status) => {
    const val = typeof status === 'object' ? (status?.value ?? 'active') : (status || 'active');
    const normalized = String(val).toLowerCase();
    return DIAGNOSIS_STATUS_MAP[normalized] ? trans(DIAGNOSIS_STATUS_MAP[normalized]) : trans('Active');
};
</script>
