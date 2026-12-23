<template>
    <ClinicLayout :title="$t('Daily & Weekly Clinical Plan')">
        <div class="space-y-6">
            <!-- Header & Controls -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Daily & Weekly Clinical Plan') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Track scheduled procedures, wound care, follow-up visits, and reproductive checks day by day.') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Scope Toggle -->
                    <div class="inline-flex rounded-xl bg-stone-100 p-1 border border-stone-200">
                        <button
                            type="button"
                            @click="navigate({ scope: 'mine' })"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="scope === 'mine' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-stone-600 hover:text-stone-900'"
                        >
                            {{ $t('My Cases') }}
                        </button>
                        <button
                            type="button"
                            @click="navigate({ scope: 'all' })"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="scope === 'all' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-stone-600 hover:text-stone-900'"
                        >
                            {{ $t('All Clinic') }}
                        </button>
                    </div>

                    <!-- Category Filter -->
                    <select
                        :value="category"
                        @change="navigate({ category: $event.target.value })"
                        class="rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700"
                    >
                        <option value="all">{{ $t('All Categories') }}</option>
                        <option value="wound_care">{{ $t('Wound Care / Dressing') }}</option>
                        <option value="clinical_check">{{ $t('Clinical Check') }}</option>
                        <option value="follow_up">{{ $t('Follow-up Exam') }}</option>
                        <option value="surgery">{{ $t('Surgery / Suturing') }}</option>
                        <option value="suture_removal">{{ $t('Suture Removal') }}</option>
                        <option value="lab_sample">{{ $t('Lab Sample') }}</option>
                        <option value="imaging">{{ $t('Ultrasound / Imaging') }}</option>
                        <option value="vaccination">{{ $t('Vaccination') }}</option>
                    </select>

                    <button
                        v-if="activeCases.length > 0"
                        type="button"
                        @click="isTaskModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition active:scale-95"
                    >
                        <span>+ {{ $t('Schedule Care Task') }}</span>
                    </button>
                </div>
            </div>

            <!-- Weekly Day Strip (Saturday -> Friday) -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs space-y-3">
                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        @click="shiftWeek(-7)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold text-stone-600 bg-stone-50 hover:bg-stone-100 border border-stone-200 transition"
                    >
                        <span class="inline-block rtl:rotate-180">&larr;</span>
                        {{ $t('Previous Week') }}
                    </button>

                    <button
                        type="button"
                        @click="navigate({ date: today })"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition"
                    >
                        {{ $t('Today') }} ({{ formatShortDate(today) }})
                    </button>

                    <button
                        type="button"
                        @click="shiftWeek(7)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold text-stone-600 bg-stone-50 hover:bg-stone-100 border border-stone-200 transition"
                    >
                        {{ $t('Next Week') }}
                        <span class="inline-block rtl:rotate-180">&rarr;</span>
                    </button>
                </div>

                <div class="grid grid-cols-7 gap-2">
                    <button
                        v-for="day in weekDays"
                        :key="day.date"
                        type="button"
                        @click="navigate({ date: day.date })"
                        class="relative flex flex-col items-center justify-center py-2.5 px-1.5 rounded-xl border text-center transition"
                        :class="
                            day.is_selected
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm'
                                : day.is_today
                                  ? 'bg-emerald-50/70 text-emerald-900 border-emerald-300 hover:bg-emerald-100/70'
                                  : 'bg-stone-50/60 text-stone-700 border-stone-200 hover:bg-stone-100'
                        "
                    >
                        <span
                            v-if="day.has_overdue"
                            class="absolute top-1.5 end-1.5 w-2 h-2 rounded-full bg-rose-500"
                        />
                        <span class="text-[10px] font-bold uppercase opacity-80">
                            {{ formatWeekday(day.date) }}
                        </span>
                        <span class="text-sm font-extrabold font-mono mt-0.5">
                            {{ day.date.slice(8, 10) }}
                        </span>
                        <span
                            class="mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold"
                            :class="
                                day.is_selected
                                    ? 'bg-white/20 text-white'
                                    : day.cases_count > 0
                                      ? 'bg-amber-100 text-amber-900'
                                      : 'bg-stone-200/70 text-stone-500'
                            "
                        >
                            {{ day.cases_count }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Overdue Alert Banner -->
            <div v-if="overdueTasks.length > 0" class="rounded-2xl bg-rose-50 border border-rose-200 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-extrabold text-rose-900">
                        {{ $t('Overdue Care Tasks (:count)', { count: overdueTasks.length }) }}
                    </span>
                    <button
                        type="button"
                        @click="showOverdue = !showOverdue"
                        class="text-xs font-bold text-rose-700 hover:underline"
                    >
                        {{ showOverdue ? $t('Hide') : $t('Show') }}
                    </button>
                </div>

                <div v-if="showOverdue" class="divide-y divide-rose-200/70 bg-white rounded-xl border border-rose-200 overflow-hidden">
                    <div
                        v-for="task in overdueTasks"
                        :key="task.id"
                        class="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
                    >
                        <div>
                            <Link :href="`/portal/cases/${task.case_id}`" class="font-extrabold text-stone-900 hover:text-emerald-700">
                                {{ task.patient_name }} ({{ task.case_number }})
                            </Link>
                            <span class="mx-1.5 text-stone-300">&bull;</span>
                            <span class="font-semibold text-rose-800">{{ task.title }}</span>
                            <span class="ms-2 font-mono text-[11px] text-rose-600">{{ task.due_date }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                @click="openCompleteModal(task)"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-700"
                            >
                                {{ $t('Complete') }}
                            </button>
                            <button
                                type="button"
                                @click="openRescheduleModal(task)"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-stone-700 bg-stone-100 hover:bg-stone-200"
                            >
                                {{ $t('Reschedule') }}
                            </button>
                            <button
                                type="button"
                                @click="openSkipModal(task)"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-stone-600 bg-white border border-stone-200 hover:bg-stone-50"
                            >
                                {{ $t('Skip') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Selected Day: Grouped Cases -->
            <div v-if="groupedCases.length === 0 && reproductiveFollowups.length === 0" class="bg-white rounded-2xl border border-stone-200 p-12 text-center text-stone-500">
                <p class="text-sm font-bold text-stone-700">{{ $t('No cases or procedures scheduled for this day.') }}</p>
                <p class="text-xs text-stone-500 mt-1">{{ $t('Pick another day from the weekly strip or schedule a new care task.') }}</p>
            </div>

            <div v-else class="space-y-4">
                <div
                    v-for="group in groupedCases"
                    :key="group.case_id"
                    class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden"
                >
                    <!-- Case Header -->
                    <div class="p-4 bg-stone-50/70 border-b border-stone-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link :href="`/portal/cases/${group.case_id}`" class="text-sm font-extrabold text-stone-900 hover:text-emerald-700">
                                {{ group.patient_name }}
                            </Link>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-white border border-stone-200 text-stone-700">
                                {{ group.case_number }}
                            </span>
                            <TriageBadge v-if="group.priority" :priority="group.priority" />
                            <span
                                v-if="group.pending_medication_doses_count > 0"
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-teal-50 text-teal-800 border border-teal-200"
                            >
                                {{ $t(':count med dose(s) today', { count: group.pending_medication_doses_count }) }}
                            </span>
                        </div>
                        <div class="text-xs text-stone-500">
                            {{ group.primary_vet_name || $t('Unassigned') }}
                            &bull;
                            <Link :href="`/portal/cases/${group.case_id}`" class="font-bold text-emerald-700 hover:underline">
                                {{ $t('Open Case') }}
                            </Link>
                        </div>
                    </div>

                    <!-- Care Tasks -->
                    <div class="divide-y divide-stone-100">
                        <div
                            v-for="task in group.care_tasks"
                            :key="task.id"
                            class="p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 text-xs"
                        >
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-stone-900 text-sm">{{ task.title }}</span>
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-stone-100 text-stone-700">
                                        {{ categoryLabel(task.category) }}
                                    </span>
                                    <span
                                        class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold"
                                        :class="Number(task.unit_price) > 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-stone-100 text-stone-600'"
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
                                <p class="text-stone-500">
                                    <span v-if="task.due_time" class="font-mono font-semibold text-stone-700 me-2">{{ task.due_time }}</span>
                                    <span v-if="task.assigned_to_name">{{ task.assigned_to_name }}</span>
                                    <span v-if="task.notes"> &bull; {{ task.notes }}</span>
                                    <span v-if="task.completion_notes" class="text-emerald-700"> &bull; {{ task.completion_notes }}</span>
                                    <span v-if="task.skip_reason" class="text-stone-500"> &bull; {{ $t('Skipped:') }} {{ task.skip_reason }}</span>
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    v-if="task.linked_visit_id"
                                    :href="`/portal/visits/${task.linked_visit_id}`"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 hover:bg-teal-100"
                                >
                                    {{ $t('Open Linked Visit') }}
                                </Link>

                                <template v-if="task.status === 'pending'">
                                    <button
                                        type="button"
                                        @click="openCompleteModal(task)"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                                    >
                                        {{ $t('Complete') }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="openRescheduleModal(task)"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 transition"
                                    >
                                        {{ $t('Reschedule') }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="openSkipModal(task)"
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

                        <!-- Scheduled Visits in this Case -->
                        <div
                            v-for="visit in group.scheduled_visits"
                            :key="visit.id"
                            class="p-4 bg-sky-50/40 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
                        >
                            <div>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-100 text-sky-800 me-2">
                                    {{ $t('Scheduled Visit') }}
                                </span>
                                <span class="font-bold text-stone-900">{{ visit.title }}</span>
                                <span v-if="visit.reason_for_visit" class="text-stone-500 ms-2">&bull; {{ visit.reason_for_visit }}</span>
                            </div>
                            <Link
                                :href="`/portal/visits/${visit.id}`"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold text-sky-800 bg-white border border-sky-200 hover:bg-sky-50 self-start sm:self-auto"
                            >
                                {{ $t('Open Visit') }}
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Reproductive Follow-ups -->
                <div v-if="reproductiveFollowups.length > 0" class="bg-white rounded-2xl border border-stone-200 p-4 space-y-3">
                    <h2 class="text-sm font-extrabold text-stone-900">
                        {{ $t('Reproductive Follow-ups (:count)', { count: reproductiveFollowups.length }) }}
                    </h2>
                    <div class="divide-y divide-stone-100">
                        <div
                            v-for="rep in reproductiveFollowups"
                            :key="rep.id"
                            class="py-2.5 flex items-center justify-between gap-3 text-xs"
                        >
                            <div>
                                <span class="font-bold text-stone-900">{{ rep.patient_name }}</span>
                                <span class="mx-1.5 text-stone-300">&bull;</span>
                                <span class="font-mono text-stone-600">{{ rep.case_number }}</span>
                                <span v-if="rep.title" class="text-stone-500 ms-2">{{ rep.title }}</span>
                            </div>
                            <Link
                                :href="`/portal/reproductive/${rep.id}`"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200"
                            >
                                {{ $t('Open Case') }}
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Schedule Care Task Modal -->
        <CareTaskModal
            :show="isTaskModalOpen"
            :active-cases="activeCases"
            :clinic-services="clinicServices"
            :clinic-staff="clinicStaff"
            :default-date="selectedDate"
            :currency="currency"
            @close="isTaskModalOpen = false"
        />

        <!-- Complete Task Modal -->
        <div
            v-if="completingTask"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="completingTask = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Complete Care Task') }}</h3>
                <p class="text-xs font-semibold text-stone-600">{{ completingTask.title }}</p>
                <form @submit.prevent="submitComplete" class="space-y-4">
                    <div>
                        <label for="complete_price" class="block text-xs font-bold text-stone-700">
                            {{ $t('Invoice Price (:currency)', { currency }) }}
                        </label>
                        <input
                            id="complete_price"
                            v-model="completeForm.unit_price"
                            type="number"
                            step="0.01"
                            min="0"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 font-mono"
                        />
                    </div>
                    <div>
                        <label for="complete_notes" class="block text-xs font-bold text-stone-700">
                            {{ $t('Completion Notes (Optional)') }}
                        </label>
                        <textarea
                            id="complete_notes"
                            v-model="completeForm.completion_notes"
                            rows="2"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                        />
                    </div>
                    <label class="flex items-center gap-2 text-xs font-semibold text-stone-700 cursor-pointer">
                        <input v-model="completeForm.start_visit" type="checkbox" class="rounded border-stone-300 text-emerald-600" />
                        <span>{{ $t('Also open a clinical visit for full SOAP / medications') }}</span>
                    </label>
                    <div v-if="Object.keys(completeForm.errors).length > 0" class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5">
                        <p v-for="(err, field) in completeForm.errors" :key="field" class="font-semibold">{{ err }}</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="completingTask = null" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="completeForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ completeForm.processing ? $t('Saving...') : $t('Mark Completed') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Reschedule Task Modal -->
        <div
            v-if="reschedulingTask"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="reschedulingTask = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Reschedule Care Task') }}</h3>
                <form @submit.prevent="submitReschedule" class="space-y-4">
                    <div>
                        <label for="resched_date" class="block text-xs font-bold text-stone-700">{{ $t('New Due Date') }} *</label>
                        <input id="resched_date" v-model="rescheduleForm.due_date" type="date" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                    </div>
                    <div>
                        <label for="resched_time" class="block text-xs font-bold text-stone-700">{{ $t('New Time (Optional)') }}</label>
                        <input id="resched_time" v-model="rescheduleForm.due_time" type="time" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                    </div>
                    <div v-if="Object.keys(rescheduleForm.errors).length > 0" class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5">
                        <p v-for="(err, field) in rescheduleForm.errors" :key="field" class="font-semibold">{{ err }}</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="reschedulingTask = null" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="rescheduleForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ rescheduleForm.processing ? $t('Saving...') : $t('Save New Date') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Skip Task Modal -->
        <div
            v-if="skippingTask"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="skippingTask = null"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">{{ $t('Skip Care Task') }}</h3>
                <form @submit.prevent="submitSkip" class="space-y-4">
                    <div>
                        <label for="skip_task_reason" class="block text-xs font-bold text-stone-700">{{ $t('Reason for Skipping') }} *</label>
                        <textarea id="skip_task_reason" v-model="skipForm.reason" rows="2" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        <p v-if="skipForm.errors.reason" class="text-xs text-rose-600 mt-1 font-semibold">{{ skipForm.errors.reason }}</p>
                    </div>
                    <div
                        v-if="Object.entries(skipForm.errors).some(([field]) => field !== 'reason')"
                        class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5"
                    >
                        <p v-for="(err, field) in skipForm.errors" :key="field" v-show="field !== 'reason'" class="font-semibold">{{ err }}</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="skippingTask = null" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="skipForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-stone-700 hover:bg-stone-800">
                            {{ skipForm.processing ? $t('Saving...') : $t('Confirm Skip') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import TriageBadge from '@/Components/TriageBadge.vue';
import CareTaskModal from '@/Components/CareTaskModal.vue';

const props = defineProps({
    selectedDate: { type: String, required: true },
    today: { type: String, required: true },
    scope: { type: String, default: 'mine' },
    category: { type: String, default: 'all' },
    weekDays: { type: Array, default: () => [] },
    groupedCases: { type: Array, default: () => [] },
    reproductiveFollowups: { type: Array, default: () => [] },
    overdueTasks: { type: Array, default: () => [] },
    activeCases: { type: Array, default: () => [] },
    clinicServices: { type: Array, default: () => [] },
    clinicStaff: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
});

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'en');

const isTaskModalOpen = ref(false);
const showOverdue = ref(true);
const completingTask = ref(null);
const reschedulingTask = ref(null);
const skippingTask = ref(null);

const completeForm = useForm({
    unit_price: '0.00',
    completion_notes: '',
    start_visit: false,
});

const rescheduleForm = useForm({
    due_date: '',
    due_time: '',
});

const skipForm = useForm({
    reason: '',
});

const navigate = (overrides = {}) => {
    router.get(
        '/portal/clinical-plan',
        {
            date: overrides.date ?? props.selectedDate,
            scope: overrides.scope ?? props.scope,
            category: overrides.category ?? props.category,
        },
        { preserveState: true, preserveScroll: true }
    );
};

const shiftWeek = (deltaDays) => {
    const dt = new Date(`${props.selectedDate}T00:00:00Z`);
    dt.setUTCDate(dt.getUTCDate() + deltaDays);
    navigate({ date: dt.toISOString().slice(0, 10) });
};

const openCompleteModal = (task) => {
    completeForm.reset();
    completeForm.unit_price = task.unit_price || '0.00';
    completingTask.value = task;
};

const submitComplete = () => {
    if (!completingTask.value) return;
    completeForm.post(`/portal/care-tasks/${completingTask.value.id}/complete`, {
        preserveScroll: true,
        onSuccess: () => {
            completingTask.value = null;
        },
    });
};

const openRescheduleModal = (task) => {
    rescheduleForm.due_date = task.due_date || props.today;
    rescheduleForm.due_time = task.due_time || '';
    reschedulingTask.value = task;
};

const submitReschedule = () => {
    if (!reschedulingTask.value) return;
    rescheduleForm.post(`/portal/care-tasks/${reschedulingTask.value.id}/reschedule`, {
        preserveScroll: true,
        onSuccess: () => {
            reschedulingTask.value = null;
        },
    });
};

const openSkipModal = (task) => {
    skipForm.reset();
    skippingTask.value = task;
};

const submitSkip = () => {
    if (!skippingTask.value) return;
    skipForm.post(`/portal/care-tasks/${skippingTask.value.id}/skip`, {
        preserveScroll: true,
        onSuccess: () => {
            skippingTask.value = null;
        },
    });
};

const cancelSeries = (task) => {
    router.post(`/portal/care-tasks/${task.id}/cancel-series`, {}, { preserveScroll: true });
};

const CATEGORY_MAP = {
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

const categoryLabel = (cat) => (CATEGORY_MAP[cat] ? trans(CATEGORY_MAP[cat]) : cat);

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

const formatWeekday = (dateStr) => {
    const dt = new Date(`${dateStr}T00:00:00Z`);
    return new Intl.DateTimeFormat(currentLocale.value === 'ar' ? 'ar-EG' : 'en-US', {
        weekday: 'short',
        timeZone: 'UTC',
    }).format(dt);
};

const formatShortDate = (dateStr) => {
    const dt = new Date(`${dateStr}T00:00:00Z`);
    return new Intl.DateTimeFormat(currentLocale.value === 'ar' ? 'ar-EG' : 'en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    }).format(dt);
};
</script>
