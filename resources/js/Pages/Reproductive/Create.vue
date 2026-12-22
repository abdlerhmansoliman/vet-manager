<template>
    <ClinicLayout :title="$t('New Reproductive Case')">
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('New Reproductive Case') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Open a dedicated breeding, follicle tracking, or pregnancy monitoring cycle.') }}
                    </p>
                </div>

                <Link href="/portal/reproductive" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    &larr; {{ $t('Back to Reproductive') }}
                </Link>
            </div>

            <div class="bg-white p-6 sm:p-8 rounded-2xl border border-stone-200 shadow-2xs">
                <form @submit.prevent="submit" class="space-y-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="patient_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Patient') }} <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="patient_id"
                                v-model="form.patient_id"
                                required
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="">{{ $t('Select female patient...') }}</option>
                                <option v-for="p in femalePatients" :key="p.id" :value="p.id">
                                    {{ p.name_or_tag }} ({{ p.species }}) — {{ p.client?.name || '' }}
                                </option>
                            </select>
                            <p v-if="form.errors.patient_id" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.patient_id }}</p>
                        </div>

                        <div>
                            <label for="attending_vet_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Veterinarian') }}
                            </label>
                            <select
                                id="attending_vet_id"
                                v-model="form.attending_vet_id"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="">{{ $t('Auto-assigned to you') }}</option>
                                <option v-for="v in vets" :key="v.id" :value="v.id">{{ v.name }}</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="title" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Title') }}
                        </label>
                        <input
                            id="title"
                            v-model="form.title"
                            type="text"
                            :placeholder="$t('e.g. Spring 2026 Breeding Cycle')"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="cycle_type" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Cycle Type') }}
                            </label>
                            <select
                                id="cycle_type"
                                v-model="form.cycle_type"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option v-for="opt in CYCLE_TYPES" :key="opt.value" :value="opt.value">{{ $t(opt.label) }}</option>
                            </select>
                        </div>

                        <div>
                            <label for="status" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Status') }}
                            </label>
                            <select
                                id="status"
                                v-model="form.status"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option v-for="opt in CASE_STATUSES" :key="opt.value" :value="opt.value">{{ $t(opt.label) }}</option>
                            </select>
                        </div>

                        <div>
                            <label for="breeding_method" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Breeding Method') }}
                            </label>
                            <select
                                id="breeding_method"
                                v-model="form.breeding_method"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="">—</option>
                                <option v-for="opt in BREEDING_METHODS" :key="opt.value" :value="opt.value">{{ $t(opt.label) }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="sire_patient_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Registered Sire (Optional)') }}
                            </label>
                            <select
                                id="sire_patient_id"
                                v-model="form.sire_patient_id"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="">—</option>
                                <option v-for="s in malePatients" :key="s.id" :value="s.id">
                                    {{ s.name_or_tag }} ({{ s.species }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="sire_name" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Sire / Stallion') }}
                            </label>
                            <input
                                id="sire_name"
                                v-model="form.sire_name"
                                type="text"
                                :placeholder="$t('External sire name...')"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="insemination_date" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Insemination Date') }}
                            </label>
                            <input
                                id="insemination_date"
                                v-model="form.insemination_date"
                                type="date"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label for="expected_delivery_date" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Expected Delivery Date') }}
                            </label>
                            <input
                                id="expected_delivery_date"
                                v-model="form.expected_delivery_date"
                                type="date"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p class="mt-1 text-[11px] text-stone-500">
                                {{ $t('Leave blank to auto-calculate from insemination date and species.') }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Notes') }}
                        </label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            rows="3"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                    </div>

                    <div class="pt-4 border-t border-stone-100 flex items-center justify-end gap-3">
                        <Link href="/portal/reproductive" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                            {{ $t('Cancel') }}
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition active:scale-95 disabled:opacity-50"
                        >
                            {{ form.processing ? $t('Saving...') : $t('Create Reproductive Case') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import { BREEDING_METHODS, CASE_STATUSES, CYCLE_TYPES } from '@/utils/reproductiveOptions';

const props = defineProps({
    patients: {
        type: Array,
        default: () => [],
    },
    vets: {
        type: Array,
        default: () => [],
    },
    selectedPatientId: {
        type: String,
        default: '',
    },
});

const femalePatients = computed(() =>
    props.patients.filter(
        (p) =>
            ['intact_female', 'spayed_female'].includes(p.gender) ||
            (props.selectedPatientId && p.id === props.selectedPatientId)
    )
);

const malePatients = computed(() =>
    props.patients.filter((p) => p.gender === 'intact_male')
);

const form = useForm({
    patient_id: props.selectedPatientId || '',
    attending_vet_id: '',
    title: '',
    cycle_type: 'breeding_tracking',
    status: 'monitoring',
    breeding_method: '',
    sire_patient_id: '',
    sire_name: '',
    insemination_date: '',
    expected_delivery_date: '',
    notes: '',
});

const submit = () => {
    form.post('/portal/reproductive');
};
</script>
