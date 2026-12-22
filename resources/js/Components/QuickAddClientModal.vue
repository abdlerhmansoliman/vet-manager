<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-stone-950/50 backdrop-blur-xs"
            @mousedown.self="handleClose"
        >
            <div
                class="w-full max-w-lg rounded-2xl bg-white border border-stone-200 shadow-xl overflow-hidden"
                role="dialog"
                aria-modal="true"
                :aria-label="$t('Quick Register Client')"
            >
                <div class="flex items-center justify-between px-5 py-4 border-b border-stone-100 bg-stone-50/70">
                    <div>
                        <h2 class="text-base font-extrabold text-stone-900">
                            {{ $t('Quick Register Client') }}
                        </h2>
                        <p class="text-xs text-stone-500 mt-0.5">
                            {{ $t('Add a new owner or stable account and select it immediately.') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="handleClose"
                        class="p-1.5 rounded-lg text-stone-400 hover:text-stone-700 hover:bg-stone-100 transition"
                        :aria-label="$t('Cancel')"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submit" class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                    <div
                        v-if="generalError"
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-medium"
                    >
                        {{ generalError }}
                    </div>

                    <!-- Client Type -->
                    <div>
                        <span class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                            {{ $t('Client Classification') }} <span class="text-rose-500">*</span>
                        </span>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="option in clientTypeOptions"
                                :key="option.value"
                                type="button"
                                @click="form.client_type = option.value"
                                :class="[
                                    'px-2.5 py-2 rounded-xl border text-xs font-bold transition text-center',
                                    form.client_type === option.value
                                        ? 'border-emerald-600 bg-emerald-50 text-emerald-900 ring-1 ring-emerald-600'
                                        : 'border-stone-200 bg-stone-50/50 text-stone-700 hover:bg-stone-100'
                                ]"
                            >
                                {{ $t(option.labelKey) }}
                            </button>
                        </div>
                        <p v-if="errors.client_type" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ errors.client_type }}
                        </p>
                    </div>

                    <!-- Full Name -->
                    <div>
                        <label for="quick_client_name" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                            {{ $t('Full Client / Business Name') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="quick_client_name"
                            v-model="form.name"
                            type="text"
                            required
                            :placeholder="$t('e.g. Johnathan Davis, Al-Rawabi Stables, Greenfield Dairy')"
                            class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="errors.name" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ errors.name }}
                        </p>
                    </div>

                    <!-- Phones -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="quick_client_phone_primary" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Primary Mobile Phone') }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="quick_client_phone_primary"
                                v-model="form.phone_primary"
                                type="tel"
                                required
                                placeholder="+971 50 123 4567"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="errors.phone_primary" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ errors.phone_primary }}
                            </p>
                        </div>

                        <div>
                            <label for="quick_client_phone_secondary" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Secondary / Night Duty Phone') }}
                            </label>
                            <input
                                id="quick_client_phone_secondary"
                                v-model="form.phone_secondary"
                                type="tel"
                                placeholder="+971 55 987 6543"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 font-mono focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="errors.phone_secondary" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ errors.phone_secondary }}
                            </p>
                        </div>
                    </div>

                    <!-- Contact Person & Physical Address -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="quick_client_contact_person" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Contact Person / Representative') }}
                            </label>
                            <input
                                id="quick_client_contact_person"
                                v-model="form.contact_person"
                                type="text"
                                :placeholder="$t('e.g. Dr. Rashid Al-Hajri (Operations Director)')"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="errors.contact_person" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ errors.contact_person }}
                            </p>
                        </div>

                        <div>
                            <label for="quick_client_physical_address" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                {{ $t('Physical Address / Farm Location') }}
                            </label>
                            <input
                                id="quick_client_physical_address"
                                v-model="form.physical_address"
                                type="text"
                                :placeholder="$t('e.g. Sector 4, Plot 108, Al Marmoum Camel Race Track')"
                                class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="errors.physical_address" class="mt-1 text-xs text-rose-600 font-medium">
                                {{ errors.physical_address }}
                            </p>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label for="quick_client_notes" class="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                            {{ $t('Internal Account Notes & Biosecurity Instructions') }}
                        </label>
                        <textarea
                            id="quick_client_notes"
                            v-model="form.notes"
                            rows="2"
                            :placeholder="$t('e.g. Biosecurity gate access code required. Special veterinary handling: Stallion nervous during venipuncture.')"
                            class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        />
                        <p v-if="errors.notes" class="mt-1 text-xs text-rose-600 font-medium">
                            {{ errors.notes }}
                        </p>
                    </div>

                    <div class="pt-3 border-t border-stone-100 flex items-center justify-end gap-3">
                        <button
                            type="button"
                            @click="handleClose"
                            :disabled="submitting"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="submitting"
                            class="px-5 py-2 rounded-xl text-xs sm:text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95 disabled:opacity-50 inline-flex items-center gap-2"
                        >
                            <span v-if="submitting" class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                            <span>{{ submitting ? $t('Saving...') : $t('Save & Select Client') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'created']);

const clientTypeOptions = [
    { value: 'individual', labelKey: 'Individual Pet Owner' },
    { value: 'farm_manager', labelKey: 'Farm Manager' },
    { value: 'livestock_enterprise', labelKey: 'Livestock Enterprise' },
];

const form = reactive({
    client_type: 'individual',
    name: '',
    phone_primary: '',
    phone_secondary: '',
    contact_person: '',
    physical_address: '',
    notes: '',
});

const errors = reactive({});
const generalError = ref('');
const submitting = ref(false);

const resetForm = () => {
    form.client_type = 'individual';
    form.name = '';
    form.phone_primary = '';
    form.phone_secondary = '';
    form.contact_person = '';
    form.physical_address = '';
    form.notes = '';
    Object.keys(errors).forEach((k) => delete errors[k]);
    generalError.value = '';
};

const handleClose = () => {
    if (submitting.value) {
        return;
    }
    resetForm();
    emit('close');
};

const getXsrfToken = () => {
    if (typeof document === 'undefined') {
        return '';
    }
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match) {
        return decodeURIComponent(match[1]);
    }
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
};

const submit = async () => {
    submitting.value = true;
    Object.keys(errors).forEach((k) => delete errors[k]);
    generalError.value = '';

    try {
        const res = await fetch('/portal/clients/quick', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify({
                client_type: form.client_type,
                name: form.name,
                phone_primary: form.phone_primary,
                phone_secondary: form.phone_secondary || null,
                contact_person: form.contact_person || null,
                physical_address: form.physical_address || null,
                notes: form.notes || null,
            }),
        });

        const data = await res.json().catch(() => ({}));

        if (res.status === 422 && data?.errors) {
            Object.entries(data.errors).forEach(([field, msgs]) => {
                errors[field] = Array.isArray(msgs) ? msgs[0] : String(msgs);
            });
            return;
        }

        if (!res.ok || !data?.client) {
            generalError.value = data?.message || trans('Unable to register client. Please try again.');
            return;
        }

        const createdClient = data.client;
        resetForm();
        emit('created', createdClient);
        emit('close');
    } catch {
        generalError.value = trans('Unable to register client. Please try again.');
    } finally {
        submitting.value = false;
    }
};
</script>
