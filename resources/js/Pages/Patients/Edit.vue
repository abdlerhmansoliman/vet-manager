<template>
    <ClinicLayout :title="`${$t('Edit Patient')}: ${patient.name_or_tag}`">
        <div class="max-w-3xl mx-auto space-y-6 pb-12">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">{{ $t('Edit Demographics (Level 1)') }}</h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">{{ $t('Update patient details, allergy warnings, and client relationship.') }}</p>
                </div>

                <Link :href="`/portal/patients/${patient.id}`" class="text-xs font-semibold text-stone-600 hover:text-stone-900 inline-flex items-center gap-1">
                    <span class="rtl:rotate-180">&larr;</span>
                    <span>{{ $t('Back to Patient Profile') }}</span>
                </Link>
            </div>

            <div class="bg-white p-6 sm:p-8 rounded-2xl border border-stone-200 shadow-2xs">
                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Owner / Client Selection with Quick Add (+) -->
                    <div>
                        <label for="client_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                            {{ $t('Patient Owner / Client') }} <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-start gap-2">
                            <SearchableSelect
                                class="flex-1"
                                input-id="client_id"
                                v-model="form.client_id"
                                :options="clientOptions"
                                :required="true"
                                :placeholder="$t('Select registered client')"
                                :search-placeholder="$t('Search clients by name or phone...')"
                                :empty-text="$t('No matching clients found.')"
                                :error="form.errors.client_id"
                            />
                            <button
                                type="button"
                                @click="showQuickAddClient = true"
                                :title="$t('Add New Client')"
                                :aria-label="$t('Add New Client')"
                                class="shrink-0 w-9 h-9 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center shadow-xs transition active:scale-95"
                            >
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                                </svg>
                            </button>
                        </div>
                        <p v-if="form.errors.client_id" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ form.errors.client_id }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name_or_tag" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Patient Name / Tag') }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="name_or_tag"
                                v-model="form.name_or_tag"
                                type="text"
                                required
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.name_or_tag" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ form.errors.name_or_tag }}
                            </p>
                        </div>

                        <div>
                            <label for="species" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">
                                {{ $t('Species') }} <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="species"
                                v-model="form.species"
                                required
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option v-for="sp in resolvedSpeciesOptions" :key="sp" :value="sp">
                                    {{ $t(sp) }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="breed" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Breed') }}</label>
                            <input
                                id="breed"
                                v-model="form.breed"
                                type="text"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label for="gender" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Gender') }}</label>
                            <select
                                id="gender"
                                v-model="form.gender"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="intact_male">{{ $t('Intact Male') }}</option>
                                <option value="neutered_male">{{ $t('Neutered Male') }}</option>
                                <option value="intact_female">{{ $t('Intact Female') }}</option>
                                <option value="spayed_female">{{ $t('Spayed Female') }}</option>
                                <option value="unknown">{{ $t('Unknown') }}</option>
                            </select>
                        </div>

                        <div>
                            <label for="status" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Status') }}</label>
                            <select
                                id="status"
                                v-model="form.status"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            >
                                <option value="active">{{ $t('Active') }}</option>
                                <option value="deceased">{{ $t('Deceased') }}</option>
                                <option value="archived">{{ $t('Archived') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="current_weight_kg" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Weight (kg)') }}</label>
                            <input
                                id="current_weight_kg"
                                v-model="form.current_weight_kg"
                                type="number"
                                step="0.01"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label for="date_of_birth" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Date of Birth') }}</label>
                            <input
                                id="date_of_birth"
                                v-model="form.date_of_birth"
                                type="date"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <div>
                            <label for="microchip_number" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Microchip #') }}</label>
                            <input
                                id="microchip_number"
                                v-model="form.microchip_number"
                                type="text"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="ear_tag_id" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Ear Tag ID') }}</label>
                            <input
                                id="ear_tag_id"
                                v-model="form.ear_tag_id"
                                type="text"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.ear_tag_id" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.ear_tag_id }}</p>
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <label for="age" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Age (Years)') }}</label>
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-stone-600 cursor-pointer">
                                    <input v-model="form.is_approximate_age" type="checkbox" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                    <span>{{ $t('Approximate') }}</span>
                                </label>
                            </div>
                            <input
                                id="age"
                                v-model="form.age"
                                type="number"
                                min="0"
                                max="100"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.age" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.age }}</p>
                        </div>

                        <div>
                            <label for="coat_color_markings" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Coat Color & Markings') }}</label>
                            <input
                                id="coat_color_markings"
                                v-model="form.coat_color_markings"
                                type="text"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.coat_color_markings" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.coat_color_markings }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="history" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('Medical History') }}</label>
                            <textarea
                                id="history"
                                v-model="form.history"
                                rows="2"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.history" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.history }}</p>
                        </div>
                        <div>
                            <label for="notes" class="block text-xs font-bold text-stone-700 uppercase tracking-wider">{{ $t('General Notes') }}</label>
                            <textarea
                                id="notes"
                                v-model="form.notes"
                                rows="2"
                                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.notes" class="mt-1 text-xs text-rose-600 font-medium">{{ form.errors.notes }}</p>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-rose-50/60 border border-rose-200 space-y-1.5">
                        <label for="high_risk_allergies" class="block text-xs font-bold text-rose-900 uppercase tracking-wider">
                            {{ $t('High-Risk Allergies & Drug Adverse Reactions') }}
                        </label>
                        <textarea
                            id="high_risk_allergies"
                            v-model="form.high_risk_allergies"
                            rows="2"
                            class="w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-xs sm:text-sm text-stone-900 focus:border-rose-500 focus:outline-none focus:ring-1 focus:ring-rose-500"
                        />
                    </div>

                    <div class="pt-4 border-t border-stone-100 flex items-center justify-end gap-3">
                        <Link :href="`/portal/patients/${patient.id}`" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition">
                            {{ $t('Cancel') }}
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95 disabled:opacity-50"
                        >
                            {{ form.processing ? $t('Saving...') : $t('Save Demographics') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <QuickAddClientModal
            :show="showQuickAddClient"
            @close="showQuickAddClient = false"
            @created="handleClientCreated"
        />
    </ClinicLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import QuickAddClientModal from '@/Components/QuickAddClientModal.vue';

const props = defineProps({
    patient: {
        type: Object,
        required: true,
    },
    clients: {
        type: Array,
        default: () => [],
    },
    speciesOptions: {
        type: Array,
        default: () => ['Canine', 'Feline', 'Equine', 'Bovine', 'Ovine', 'Caprine', 'Avian', 'Exotic'],
    },
});

const localClients = ref([...props.clients]);
watch(
    () => props.clients,
    (next) => {
        localClients.value = [...(next || [])];
    }
);

const showQuickAddClient = ref(false);

const clientOptions = computed(() =>
    localClients.value.map((c) => ({
        value: c.id,
        label: c.name,
        sublabel: c.phone_primary || c.phone || '',
    }))
);

const resolvedSpeciesOptions = computed(() => {
    const list = [...(props.speciesOptions || [])];
    if (form.species && !list.includes(form.species)) {
        list.push(form.species);
    }
    return list;
});

const initialAllergies = Array.isArray(props.patient.allergies)
    ? props.patient.allergies.join(', ')
    : (props.patient.high_risk_allergies || '');

const form = useForm({
    client_id: props.patient.client_id || '',
    name_or_tag: props.patient.name_or_tag || '',
    species: props.patient.species || 'Canine',
    breed: props.patient.breed || '',
    gender: props.patient.gender || 'unknown',
    date_of_birth: props.patient.date_of_birth ? props.patient.date_of_birth.substring(0, 10) : '',
    age: props.patient.age ?? '',
    is_approximate_age: Boolean(props.patient.is_approximate_age),
    current_weight_kg: props.patient.current_weight_kg || '',
    microchip_number: props.patient.microchip_number || '',
    ear_tag_id: props.patient.ear_tag_id || '',
    coat_color_markings: props.patient.coat_color_markings || '',
    high_risk_allergies: initialAllergies,
    status: props.patient.status || 'active',
    history: props.patient.history || '',
    notes: props.patient.notes || '',
});

const handleClientCreated = (newClient) => {
    if (!newClient?.id) {
        return;
    }
    if (!localClients.value.some((c) => c.id === newClient.id)) {
        localClients.value = [newClient, ...localClients.value];
    }
    form.client_id = newClient.id;
};

const submit = () => {
    form.put(`/portal/patients/${props.patient.id}`);
};
</script>
