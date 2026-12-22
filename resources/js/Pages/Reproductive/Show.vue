<template>
    <ClinicLayout :title="`${reproductiveCase.case_number} — ${reproductiveCase.patient?.name_or_tag || $t('Reproductive')}`" :full-width="true">
        <div class="space-y-6">
            <!-- Header & Summary Ribbon -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-extrabold px-2.5 py-1 rounded-lg bg-stone-900 text-white">
                                {{ reproductiveCase.case_number }}
                            </span>
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-teal-50 text-teal-800">
                                {{ $t(labelFor(CYCLE_TYPES, reproductiveCase.cycle_type)) }}
                            </span>
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-stone-100 text-stone-800">
                                {{ $t(labelFor(CASE_STATUSES, reproductiveCase.status)) }}
                            </span>
                            <span
                                v-if="reproductiveCase.latest_pregnancy_status"
                                class="px-2.5 py-1 rounded-full text-xs font-bold"
                                :class="reproductiveCase.latest_pregnancy_status === 'pregnant' ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-600'"
                            >
                                {{ $t(labelFor(PREGNANCY_CHECKS, reproductiveCase.latest_pregnancy_status)) }}
                            </span>
                        </div>
                        <h1 class="text-xl font-extrabold text-stone-900">
                            {{ reproductiveCase.title || $t(labelFor(CYCLE_TYPES, reproductiveCase.cycle_type)) }}
                        </h1>
                        <p class="text-xs text-stone-500 flex flex-wrap items-center gap-2">
                            <Link
                                v-if="reproductiveCase.patient"
                                :href="`/portal/patients/${reproductiveCase.patient.id}`"
                                class="font-bold text-emerald-700 hover:underline"
                            >
                                {{ reproductiveCase.patient.name_or_tag }}
                            </Link>
                            <span class="capitalize">({{ reproductiveCase.patient?.species || '—' }})</span>
                            <span>&bull;</span>
                            <span>{{ $t('Owner') }}: <strong>{{ reproductiveCase.patient?.client?.name || '—' }}</strong></span>
                            <span v-if="reproductiveCase.patient?.client?.phone_primary">({{ reproductiveCase.patient.client.phone_primary }})</span>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            :href="`/portal/reproductive/${reproductiveCase.id}/pdf`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition"
                        >
                            {{ $t('Export PDF') }}
                        </a>
                        <Link
                            :href="`/portal/reproductive/${reproductiveCase.id}/edit`"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-700 bg-stone-100 hover:bg-stone-200 transition"
                        >
                            {{ $t('Edit') }}
                        </Link>
                        <button
                            v-if="!hasSignedVisits"
                            type="button"
                            @click="deleteCase"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 transition"
                        >
                            {{ $t('Delete') }}
                        </button>
                    </div>
                </div>

                <!-- Summary Grid -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-stone-100 text-xs">
                    <div>
                        <span class="text-stone-400 block">{{ $t('Sire / Stallion') }}</span>
                        <strong class="text-stone-800">{{ reproductiveCase.sire_name || reproductiveCase.sire_patient?.name_or_tag || '—' }}</strong>
                    </div>
                    <div>
                        <span class="text-stone-400 block">{{ $t('Breeding Method') }}</span>
                        <strong class="text-stone-800">
                            {{ reproductiveCase.breeding_method ? $t(labelFor(BREEDING_METHODS, reproductiveCase.breeding_method)) : '—' }}
                        </strong>
                    </div>
                    <div>
                        <span class="text-stone-400 block">{{ $t('Insemination Date') }}</span>
                        <strong class="text-stone-800">{{ reproductiveCase.insemination_date || '—' }}</strong>
                    </div>
                    <div>
                        <span class="text-stone-400 block">{{ $t('Expected Delivery Date') }}</span>
                        <strong class="text-emerald-700">{{ reproductiveCase.expected_delivery_date || '—' }}</strong>
                    </div>
                </div>
            </div>

            <!-- Cycle Progression Comparison Table -->
            <div class="p-5 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-3">
                <h2 class="text-sm font-extrabold text-stone-900">{{ $t('Cycle Progression') }}</h2>
                <div v-if="visits.length === 0" class="py-6 text-center text-xs text-stone-500">
                    {{ $t('No visits recorded yet.') }}
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-200 text-xs">
                        <thead class="bg-stone-50 text-stone-600 text-[10px] uppercase font-bold">
                            <tr>
                                <th class="px-3 py-2 text-start">#</th>
                                <th class="px-3 py-2 text-start">{{ $t('Date') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Pregnancy Check') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Right Ovary (R. Ovary)') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Left Ovary (L. Ovary)') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Uterine Edema') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Cervix') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Uterine Tone') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Insemination Time Advice') }}</th>
                                <th class="px-3 py-2 text-start">{{ $t('Next Visit') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="v in visits"
                                :key="v.id"
                                @click="selectVisit(v)"
                                class="cursor-pointer transition"
                                :class="!isCreatingNewVisit && activeVisitId === v.id ? 'bg-emerald-50/70' : 'hover:bg-stone-50'"
                            >
                                <td class="px-3 py-2 font-bold text-stone-900">
                                    {{ v.visit_number }}
                                    <span v-if="v.is_signed" class="ms-1 text-emerald-700" :title="$t('Signed & Locked')">🔒</span>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ formatDateTime(v.visit_date) }}</td>
                                <td class="px-3 py-2">{{ v.pregnancy_check ? $t(labelFor(PREGNANCY_CHECKS, v.pregnancy_check)) : '—' }}</td>
                                <td class="px-3 py-2">{{ v.right_ovary || '—' }}</td>
                                <td class="px-3 py-2">{{ v.left_ovary || '—' }}</td>
                                <td class="px-3 py-2">{{ v.uterine_edema ? $t(labelFor(UTERINE_EDEMA_GRADES, v.uterine_edema)) : '—' }}</td>
                                <td class="px-3 py-2">
                                    {{ (v.cervix || []).length ? v.cervix.map((c) => $t(labelFor(CERVIX_STATES, c))).join(', ') : '—' }}
                                </td>
                                <td class="px-3 py-2">{{ v.uterine_tone ? $t(labelFor(UTERINE_TONES, v.uterine_tone)) : '—' }}</td>
                                <td class="px-3 py-2">
                                    {{ (v.insemination_time_advice || []).length ? v.insemination_time_advice.map((a) => $t(labelFor(INSEMINATION_ADVICE_OPTIONS, a))).join(', ') : '—' }}
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ v.next_visit_date || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Horizontal Visit Tabs -->
            <div class="flex flex-wrap items-center gap-2 border-b border-stone-200 pb-2">
                <button
                    v-for="v in visits"
                    :key="`tab-${v.id}`"
                    type="button"
                    @click="selectVisit(v)"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                    :class="!isCreatingNewVisit && activeVisitId === v.id
                        ? 'bg-emerald-600 text-white shadow-xs'
                        : 'bg-white text-stone-700 border border-stone-200 hover:bg-stone-50'"
                >
                    <span>{{ v.visit_number === 1 ? $t('1st Visit (Main)') : `${$t('Reproductive Visit')} #${v.visit_number}` }}</span>
                    <span v-if="v.is_signed">🔒</span>
                </button>

                <button
                    type="button"
                    @click="startNewVisit"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition"
                    :class="isCreatingNewVisit
                        ? 'bg-teal-700 text-white shadow-xs'
                        : 'bg-teal-50 text-teal-800 border border-teal-200 hover:bg-teal-100'"
                >
                    + {{ $t('Add Visit') }}
                </button>
            </div>

            <!-- Active Visit Form + Media + eMAR -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left 2 cols: Reproductive Exam Form -->
                <div class="lg:col-span-2 p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-stone-100">
                        <div>
                            <h3 class="text-base font-extrabold text-stone-900">
                                {{ isCreatingNewVisit
                                    ? $t('New Reproductive Visit')
                                    : (activeVisit?.visit_number === 1 ? $t('1st Visit (Main)') : `${$t('Reproductive Visit')} #${activeVisit?.visit_number}`) }}
                            </h3>
                            <p v-if="!isCreatingNewVisit && activeVisit?.is_signed" class="text-xs font-bold text-emerald-700 mt-0.5">
                                🔒 {{ $t('Signed & Locked') }} — {{ formatDateTime(activeVisit.signed_at) }}
                            </p>
                        </div>

                        <div v-if="!isCreatingNewVisit && activeVisit && !activeVisit.is_signed" class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="signVisit"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition"
                            >
                                {{ $t('Sign & Lock') }}
                            </button>
                            <button
                                type="button"
                                @click="deleteVisit"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 transition"
                            >
                                {{ $t('Delete') }}
                            </button>
                        </div>
                    </div>

                    <form @submit.prevent="saveVisit" class="space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Date') }}</label>
                                <input
                                    v-model="visitForm.visit_date"
                                    type="datetime-local"
                                    :disabled="isLocked"
                                    required
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Veterinarian') }}</label>
                                <select
                                    v-model="visitForm.vet_id"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                >
                                    <option value="">—</option>
                                    <option v-for="v in vets" :key="v.id" :value="v.id">{{ v.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Next Visit') }}</label>
                                <input
                                    v-model="visitForm.next_visit_date"
                                    type="date"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                            </div>
                        </div>

                        <!-- Pregnancy Check -->
                        <div>
                            <label class="block text-[11px] font-bold text-stone-700 mb-1.5">{{ $t('Pregnancy Check') }}</label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="opt in PREGNANCY_CHECKS"
                                    :key="opt.value"
                                    type="button"
                                    :disabled="isLocked"
                                    @click="visitForm.pregnancy_check = visitForm.pregnancy_check === opt.value ? '' : opt.value"
                                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold border transition disabled:opacity-60"
                                    :class="visitForm.pregnancy_check === opt.value
                                        ? 'bg-emerald-600 text-white border-emerald-600'
                                        : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                                >
                                    {{ $t(opt.label) }}
                                </button>
                            </div>
                        </div>

                        <!-- R. Ovary & L. Ovary with Quick Chips -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Right Ovary (R. Ovary)') }}</label>
                                <input
                                    v-model="visitForm.right_ovary"
                                    type="text"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                                <div v-if="!isLocked" class="mt-1.5 flex flex-wrap gap-1">
                                    <button
                                        v-for="chip in OVARY_QUICK_CHIPS"
                                        :key="`r-${chip}`"
                                        type="button"
                                        @click="appendOvaryChip('right_ovary', chip)"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-stone-100 text-stone-700 hover:bg-emerald-100 hover:text-emerald-800 transition"
                                    >
                                        + {{ chip }}
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Left Ovary (L. Ovary)') }}</label>
                                <input
                                    v-model="visitForm.left_ovary"
                                    type="text"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                                <div v-if="!isLocked" class="mt-1.5 flex flex-wrap gap-1">
                                    <button
                                        v-for="chip in OVARY_QUICK_CHIPS"
                                        :key="`l-${chip}`"
                                        type="button"
                                        @click="appendOvaryChip('left_ovary', chip)"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-stone-100 text-stone-700 hover:bg-emerald-100 hover:text-emerald-800 transition"
                                    >
                                        + {{ chip }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Uterine Edema & Uterine Tone -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700 mb-1.5">{{ $t('Uterine Edema') }}</label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="opt in UTERINE_EDEMA_GRADES"
                                        :key="opt.value"
                                        type="button"
                                        :disabled="isLocked"
                                        @click="visitForm.uterine_edema = visitForm.uterine_edema === opt.value ? '' : opt.value"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold border transition disabled:opacity-60"
                                        :class="visitForm.uterine_edema === opt.value
                                            ? 'bg-emerald-600 text-white border-emerald-600'
                                            : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                                    >
                                        {{ $t(opt.label) }}
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-stone-700 mb-1.5">{{ $t('Uterine Tone') }}</label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="opt in UTERINE_TONES"
                                        :key="opt.value"
                                        type="button"
                                        :disabled="isLocked"
                                        @click="visitForm.uterine_tone = visitForm.uterine_tone === opt.value ? '' : opt.value"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold border transition disabled:opacity-60"
                                        :class="visitForm.uterine_tone === opt.value
                                            ? 'bg-emerald-600 text-white border-emerald-600'
                                            : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                                    >
                                        {{ $t(opt.label) }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Cervix (Multi-select) -->
                        <div>
                            <label class="block text-[11px] font-bold text-stone-700 mb-1.5">
                                {{ $t('Cervix') }} <span class="text-stone-400 font-normal">({{ $t('Multi-select') }})</span>
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="opt in CERVIX_STATES"
                                    :key="opt.value"
                                    type="button"
                                    :disabled="isLocked"
                                    @click="toggleMulti('cervix', opt.value)"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold border transition disabled:opacity-60"
                                    :class="visitForm.cervix.includes(opt.value)
                                        ? 'bg-teal-700 text-white border-teal-700'
                                        : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                                >
                                    {{ $t(opt.label) }}
                                </button>
                            </div>
                        </div>

                        <!-- Uterus -->
                        <div>
                            <label class="block text-[11px] font-bold text-stone-700">{{ $t('Uterus') }}</label>
                            <input
                                v-model="visitForm.uterus"
                                type="text"
                                :disabled="isLocked"
                                class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                            />
                        </div>

                        <!-- Insemination Time Advice (Multi-select) -->
                        <div>
                            <label class="block text-[11px] font-bold text-stone-700 mb-1.5">
                                {{ $t('Insemination Time Advice') }} <span class="text-stone-400 font-normal">({{ $t('Multi-select') }})</span>
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="opt in INSEMINATION_ADVICE_OPTIONS"
                                    :key="opt.value"
                                    type="button"
                                    :disabled="isLocked"
                                    @click="toggleMulti('insemination_time_advice', opt.value)"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold border transition disabled:opacity-60"
                                    :class="visitForm.insemination_time_advice.includes(opt.value)
                                        ? 'bg-emerald-600 text-white border-emerald-600'
                                        : 'bg-white text-stone-700 border-stone-300 hover:bg-stone-50'"
                                >
                                    {{ $t(opt.label) }}
                                </button>
                            </div>
                        </div>

                        <!-- Medications Notes & General Notes -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Medication Notes') }}</label>
                                <textarea
                                    v-model="visitForm.medications_notes"
                                    rows="2"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-stone-700">{{ $t('Notes') }}</label>
                                <textarea
                                    v-model="visitForm.notes"
                                    rows="2"
                                    :disabled="isLocked"
                                    class="mt-1 w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900 disabled:bg-stone-100"
                                />
                            </div>
                        </div>

                        <div v-if="!isLocked" class="pt-3 border-t border-stone-100 flex justify-end">
                            <button
                                type="submit"
                                :disabled="visitForm.processing"
                                class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition disabled:opacity-50"
                            >
                                {{ visitForm.processing ? $t('Saving...') : (isCreatingNewVisit ? $t('Create Visit') : $t('Save Visit')) }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Right Column: eMAR Medications + Ultrasound Gallery -->
                <div class="space-y-6">
                    <!-- eMAR Medications Panel -->
                    <div class="p-5 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                        <h3 class="text-sm font-extrabold text-stone-900">{{ $t('Medications') }} (eMAR)</h3>

                        <div v-if="isCreatingNewVisit" class="text-xs text-stone-500">
                            {{ $t('Save this visit first to administer inventory medications.') }}
                        </div>

                        <template v-else>
                            <div v-if="(activeVisit?.dose_administrations || []).length === 0" class="text-xs text-stone-500">
                                {{ $t('No doses administered on this visit.') }}
                            </div>
                            <div v-else class="space-y-2">
                                <div
                                    v-for="dose in activeVisit.dose_administrations"
                                    :key="dose.id"
                                    class="p-2.5 rounded-xl bg-stone-50 border border-stone-200 text-xs"
                                >
                                    <div class="font-bold text-stone-900">{{ dose.product_name }}</div>
                                    <div class="text-stone-600">
                                        {{ dose.dose_amount_base_units }} {{ dose.base_unit }}
                                        <span v-if="dose.route_administered">&bull; {{ dose.route_administered }}</span>
                                    </div>
                                    <div v-if="dose.clinical_notes" class="text-[11px] text-stone-500 mt-0.5">{{ dose.clinical_notes }}</div>
                                </div>
                            </div>

                            <form v-if="!isLocked" @submit.prevent="submitDose" class="pt-3 border-t border-stone-100 space-y-2.5">
                                <select
                                    v-model="doseForm.product_id"
                                    required
                                    class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                                >
                                    <option value="">{{ $t('Select medication...') }}</option>
                                    <option v-for="prod in products" :key="prod.id" :value="prod.id">
                                        {{ prod.name }} ({{ prod.base_unit }})
                                    </option>
                                </select>
                                <div class="grid grid-cols-2 gap-2">
                                    <input
                                        v-model="doseForm.dose_amount_base_units"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        :placeholder="$t('Dose')"
                                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                                    />
                                    <input
                                        v-model="doseForm.route_administered"
                                        type="text"
                                        :placeholder="$t('Route')"
                                        class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                                    />
                                </div>
                                <input
                                    v-model="doseForm.clinical_notes"
                                    type="text"
                                    :placeholder="$t('Notes')"
                                    class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                                />
                                <button
                                    type="submit"
                                    :disabled="doseForm.processing"
                                    class="w-full px-3 py-2 rounded-xl text-xs font-bold text-white bg-teal-700 hover:bg-teal-800 transition disabled:opacity-50"
                                >
                                    {{ $t('Administer Dose') }}
                                </button>
                            </form>
                        </template>
                    </div>

                    <!-- Ultrasound Images Gallery -->
                    <div class="p-5 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                        <h3 class="text-sm font-extrabold text-stone-900">{{ $t('Ultrasound Images') }}</h3>

                        <div v-if="isCreatingNewVisit" class="text-xs text-stone-500">
                            {{ $t('Save this visit first to upload ultrasound images.') }}
                        </div>

                        <template v-else>
                            <div v-if="(activeVisit?.images || []).length === 0" class="text-xs text-stone-500">
                                {{ $t('No ultrasound images uploaded yet.') }}
                            </div>
                            <div v-else class="grid grid-cols-2 gap-2.5">
                                <div
                                    v-for="img in activeVisit.images"
                                    :key="img.id"
                                    class="rounded-xl border border-stone-200 overflow-hidden bg-stone-50"
                                >
                                    <a :href="img.url" target="_blank" rel="noopener noreferrer" class="block">
                                        <img :src="img.url" :alt="img.title || $t('Ultrasound Images')" class="w-full h-24 object-cover" loading="lazy" />
                                    </a>
                                    <div class="p-1.5 flex items-center justify-between gap-1 text-[10px]">
                                        <span class="truncate font-semibold text-stone-700">{{ img.title || $t('Ultrasound') }}</span>
                                        <button
                                            v-if="!isLocked"
                                            type="button"
                                            @click="deleteImage(img.id)"
                                            class="text-rose-600 hover:text-rose-800 font-bold shrink-0"
                                        >
                                            ×
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <form v-if="!isLocked" @submit.prevent="uploadImage" class="pt-3 border-t border-stone-100 space-y-2.5">
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                    @change="onFileSelected"
                                    class="w-full text-xs text-stone-700"
                                />
                                <input
                                    v-model="imageForm.title"
                                    type="text"
                                    :placeholder="$t('Image caption (optional)...')"
                                    class="w-full rounded-xl border border-stone-300 px-3 py-2 text-xs text-stone-900"
                                />
                                <button
                                    type="submit"
                                    :disabled="imageForm.processing"
                                    class="w-full px-3 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition disabled:opacity-50"
                                >
                                    {{ $t('Upload Ultrasound') }}
                                </button>
                            </form>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import {
    BREEDING_METHODS,
    CASE_STATUSES,
    CERVIX_STATES,
    CYCLE_TYPES,
    INSEMINATION_ADVICE_OPTIONS,
    OVARY_QUICK_CHIPS,
    PREGNANCY_CHECKS,
    UTERINE_EDEMA_GRADES,
    UTERINE_TONES,
    labelFor,
} from '@/utils/reproductiveOptions';

const props = defineProps({
    reproductiveCase: {
        type: Object,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
    vets: {
        type: Array,
        default: () => [],
    },
});

const visits = computed(() => props.reproductiveCase.visits || []);
const hasSignedVisits = computed(() => visits.value.some((v) => v.is_signed));

const activeVisitId = ref(visits.value.length ? visits.value[visits.value.length - 1].id : null);
const isCreatingNewVisit = ref(visits.value.length === 0);

const activeVisit = computed(() => visits.value.find((v) => v.id === activeVisitId.value) || null);
const isLocked = computed(() => !isCreatingNewVisit.value && Boolean(activeVisit.value?.is_signed));

const toDateTimeLocal = (iso) => {
    if (!iso) {
        return new Date().toISOString().slice(0, 16);
    }
    return String(iso).slice(0, 16);
};

const visitForm = useForm({
    visit_date: toDateTimeLocal(null),
    vet_id: '',
    pregnancy_check: '',
    right_ovary: '',
    left_ovary: '',
    uterine_edema: '',
    cervix: [],
    uterine_tone: '',
    uterus: '',
    insemination_time_advice: [],
    medications_notes: '',
    notes: '',
    next_visit_date: '',
});

const syncFormToActiveVisit = () => {
    if (isCreatingNewVisit.value || !activeVisit.value) {
        const lastVisit = visits.value[visits.value.length - 1];
        visitForm.visit_date = lastVisit?.next_visit_date
            ? `${lastVisit.next_visit_date}T09:00`
            : toDateTimeLocal(null);
        visitForm.vet_id = props.reproductiveCase.attending_vet_id || '';
        visitForm.pregnancy_check = '';
        visitForm.right_ovary = '';
        visitForm.left_ovary = '';
        visitForm.uterine_edema = '';
        visitForm.cervix = [];
        visitForm.uterine_tone = '';
        visitForm.uterus = '';
        visitForm.insemination_time_advice = [];
        visitForm.medications_notes = '';
        visitForm.notes = '';
        visitForm.next_visit_date = '';
        return;
    }

    const v = activeVisit.value;
    visitForm.visit_date = toDateTimeLocal(v.visit_date);
    visitForm.vet_id = v.vet_id || '';
    visitForm.pregnancy_check = v.pregnancy_check || '';
    visitForm.right_ovary = v.right_ovary || '';
    visitForm.left_ovary = v.left_ovary || '';
    visitForm.uterine_edema = v.uterine_edema || '';
    visitForm.cervix = Array.isArray(v.cervix) ? [...v.cervix] : [];
    visitForm.uterine_tone = v.uterine_tone || '';
    visitForm.uterus = v.uterus || '';
    visitForm.insemination_time_advice = Array.isArray(v.insemination_time_advice)
        ? [...v.insemination_time_advice]
        : [];
    visitForm.medications_notes = v.medications_notes || '';
    visitForm.notes = v.notes || '';
    visitForm.next_visit_date = v.next_visit_date || '';
};

watch([activeVisitId, isCreatingNewVisit, visits], syncFormToActiveVisit, { immediate: true });

const selectVisit = (visit) => {
    isCreatingNewVisit.value = false;
    activeVisitId.value = visit.id;
};

const startNewVisit = () => {
    isCreatingNewVisit.value = true;
    activeVisitId.value = null;
};

const appendOvaryChip = (field, chip) => {
    const current = (visitForm[field] || '').trim();
    visitForm[field] = current ? `${current}, ${chip}` : chip;
};

const toggleMulti = (field, value) => {
    const list = visitForm[field];
    const idx = list.indexOf(value);
    if (idx >= 0) {
        list.splice(idx, 1);
    } else {
        list.push(value);
    }
};

const saveVisit = () => {
    if (isCreatingNewVisit.value) {
        visitForm.post(`/portal/reproductive/${props.reproductiveCase.id}/visits`, {
            preserveScroll: true,
            onSuccess: () => {
                isCreatingNewVisit.value = false;
                if (visits.value.length) {
                    activeVisitId.value = visits.value[visits.value.length - 1].id;
                }
            },
        });
        return;
    }

    visitForm.put(`/portal/reproductive-visits/${activeVisit.value.id}`, {
        preserveScroll: true,
    });
};

const signVisit = () => {
    if (!activeVisit.value) {
        return;
    }
    if (!window.confirm(trans('Sign and lock this reproductive visit? This action cannot be undone.'))) {
        return;
    }
    router.post(`/portal/reproductive-visits/${activeVisit.value.id}/sign`, {}, { preserveScroll: true });
};

const deleteVisit = () => {
    if (!activeVisit.value) {
        return;
    }
    if (!window.confirm(trans('Delete this reproductive visit?'))) {
        return;
    }
    router.delete(`/portal/reproductive-visits/${activeVisit.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            if (visits.value.length) {
                activeVisitId.value = visits.value[visits.value.length - 1].id;
                isCreatingNewVisit.value = false;
            } else {
                startNewVisit();
            }
        },
    });
};

const deleteCase = () => {
    if (!window.confirm(trans('Delete this reproductive case?'))) {
        return;
    }
    router.delete(`/portal/reproductive/${props.reproductiveCase.id}`);
};

const doseForm = useForm({
    product_id: '',
    dose_amount_base_units: '',
    route_administered: 'IM',
    clinical_notes: '',
});

const submitDose = () => {
    if (!activeVisit.value) {
        return;
    }
    doseForm.post(`/portal/reproductive-visits/${activeVisit.value.id}/doses`, {
        preserveScroll: true,
        onSuccess: () => doseForm.reset('product_id', 'dose_amount_base_units', 'clinical_notes'),
    });
};

const imageForm = useForm({
    file: null,
    title: '',
});

const onFileSelected = (event) => {
    imageForm.file = event.target.files?.[0] || null;
};

const uploadImage = () => {
    if (!activeVisit.value || !imageForm.file) {
        return;
    }
    imageForm.post(`/portal/reproductive-visits/${activeVisit.value.id}/images`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => imageForm.reset(),
    });
};

const deleteImage = (imageId) => {
    if (!activeVisit.value) {
        return;
    }
    router.delete(`/portal/reproductive-visits/${activeVisit.value.id}/images/${imageId}`, {
        preserveScroll: true,
    });
};

const formatDateTime = (iso) => {
    if (!iso) {
        return '—';
    }
    return String(iso).slice(0, 16).replace('T', ' ');
};
</script>
