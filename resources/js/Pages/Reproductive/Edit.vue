<template>
    <ClinicLayout :title="`${$t('Edit')}: ${reproductiveCase.case_number}`">
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Edit Reproductive Case') }} — {{ reproductiveCase.case_number }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ reproductiveCase.patient?.name_or_tag }}
                    </p>
                </div>

                <Link :href="`/portal/reproductive/${reproductiveCase.id}`" class="text-xs font-semibold text-stone-600 hover:text-stone-900">
                    &larr; {{ $t('Back to Case') }}
                </Link>
            </div>

            <div class="bg-white p-6 sm:p-8 rounded-2xl border border-stone-200 shadow-2xs">
                <form @submit.prevent="submit" class="space-y-5">
                    <div>
                        <label for="title" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Title') }}
                        </label>
                        <input
                            id="title"
                            v-model="form.title"
                            type="text"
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

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="attending_vet_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Veterinarian') }}
                            </label>
                            <select
                                id="attending_vet_id"
                                v-model="form.attending_vet_id"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="">—</option>
                                <option v-for="v in vets" :key="v.id" :value="v.id">{{ v.name }}</option>
                            </select>
                        </div>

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
                        <Link :href="`/portal/reproductive/${reproductiveCase.id}`" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                            {{ $t('Cancel') }}
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition active:scale-95 disabled:opacity-50"
                        >
                            {{ form.processing ? $t('Saving...') : $t('Save Changes') }}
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
    reproductiveCase: {
        type: Object,
        required: true,
    },
    patients: {
        type: Array,
        default: () => [],
    },
    vets: {
        type: Array,
        default: () => [],
    },
});

const malePatients = computed(() =>
    props.patients.filter((p) => p.gender === 'intact_male')
);

const form = useForm({
    attending_vet_id: props.reproductiveCase.attending_vet_id || '',
    title: props.reproductiveCase.title || '',
    cycle_type: props.reproductiveCase.cycle_type || 'breeding_tracking',
    status: props.reproductiveCase.status || 'monitoring',
    breeding_method: props.reproductiveCase.breeding_method || '',
    sire_patient_id: props.reproductiveCase.sire_patient_id || '',
    sire_name: props.reproductiveCase.sire_name || '',
    insemination_date: props.reproductiveCase.insemination_date || '',
    expected_delivery_date: props.reproductiveCase.expected_delivery_date || '',
    notes: props.reproductiveCase.notes || '',
});

const submit = () => {
    form.put(`/portal/reproductive/${props.reproductiveCase.id}`);
};
</script>
