<template>
    <ClinicLayout :title="`${$t('Edit Visit')}: ${visit.title}`">
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Edit Visit Metadata (Level 3)') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Update visit title, encounter classification, or reason for visit.') }}
                    </p>
                </div>

                <Link
                    :href="`/portal/visits/${visit.id}`"
                    class="inline-flex items-center gap-1 whitespace-nowrap text-xs font-semibold text-stone-600 hover:text-stone-900"
                >
                    <span class="inline-block rtl:rotate-180">&larr;</span>
                    <span>{{ $t('Back to Visit Workspace') }}</span>
                </Link>
            </div>

            <div class="bg-white p-6 sm:p-8 rounded-2xl border border-stone-200 shadow-2xs">
                <form @submit.prevent="submit" class="space-y-6">
                    <div>
                        <label for="title" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Visit Title') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="title"
                            v-model="form.title"
                            type="text"
                            required
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ form.errors.title }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="visit_type" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Visit Type') }} <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="visit_type"
                                v-model="form.visit_type"
                                required
                                class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="consultation">{{ $t('Initial Consultation') }}</option>
                                <option value="follow_up">{{ $t('Follow-up Visit') }}</option>
                                <option value="inpatient_rounds">{{ $t('Inpatient Clinical Rounds') }}</option>
                                <option value="surgical_procedure">{{ $t('Surgical Procedure') }}</option>
                                <option value="emergency_intake">{{ $t('Emergency Triage Intake') }}</option>
                                <option value="field_visit">{{ $t('Field / Farm Visit') }}</option>
                                <option v-if="form.visit_type === 'outpatient'" value="outpatient">
                                    {{ $t('Outpatient Consultation (Legacy)') }}
                                </option>
                            </select>
                            <p v-if="form.errors.visit_type" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ form.errors.visit_type }}
                            </p>
                        </div>

                        <div>
                            <label for="visit_date" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Date & Time') }}
                            </label>
                            <input
                                id="visit_date"
                                v-model="form.visit_date"
                                type="datetime-local"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.visit_date" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ form.errors.visit_date }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="reason_for_visit" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                            {{ $t('Clinical Reason for Visit') }}
                        </label>
                        <textarea
                            id="reason_for_visit"
                            v-model="form.reason_for_visit"
                            rows="3"
                            class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="form.errors.reason_for_visit" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ form.errors.reason_for_visit }}
                        </p>
                    </div>

                    <div class="pt-4 border-t border-stone-100 flex items-center justify-end gap-3">
                        <Link :href="`/portal/visits/${visit.id}`" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                            {{ $t('Cancel') }}
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95 disabled:opacity-50"
                        >
                            {{ form.processing ? $t('Saving...') : $t('Save Visit Metadata') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { useForm, Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';

const props = defineProps({
    visit: {
        type: Object,
        required: true,
    },
});

const form = useForm({
    title: props.visit.title || '',
    visit_type: props.visit.visit_type || 'consultation',
    reason_for_visit: props.visit.reason_for_visit || '',
    visit_date: props.visit.visit_date ? props.visit.visit_date.substring(0, 16) : '',
});

const submit = () => {
    form.put(`/portal/visits/${props.visit.id}`);
};
</script>
