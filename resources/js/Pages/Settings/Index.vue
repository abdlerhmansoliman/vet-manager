<template>
    <Head :title="$t('Clinic Settings')" />

    <ClinicLayout :title="$t('Clinic Settings')">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Clinic Profile & Branding') }}
                    </h1>
                    <p class="text-xs text-stone-500 mt-0.5">
                        {{ $t('Manage your clinic identity, logo, regional defaults, workflow rules, and notifications.') }}
                    </p>
                </div>

                <span
                    v-if="!canManageClinic"
                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                >
                    {{ $t('Read-only: Only Clinic Owners or Head Vets can edit settings') }}
                </span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left Column: Logo & Storage Overview -->
                <div class="space-y-6">
                    <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 space-y-4">
                        <div>
                            <h2 class="text-sm font-bold text-stone-900">{{ $t('Clinic Logo') }}</h2>
                            <p class="text-xs text-stone-500 mt-0.5">
                                {{ $t('Displayed in the Clinic Portal and on exported PDF reports.') }}
                            </p>
                        </div>

                        <div class="flex items-center gap-4">
                            <div class="w-20 h-20 rounded-2xl border border-stone-200 bg-stone-50 flex items-center justify-center overflow-hidden shrink-0">
                                <img
                                    v-if="logoPreview || clinicSettings.logo_url"
                                    :src="logoPreview || clinicSettings.logo_url"
                                    :alt="clinicSettings.name"
                                    class="w-full h-full object-cover"
                                />
                                <span v-else class="text-2xl font-extrabold text-emerald-700">
                                    {{ (clinicSettings.name || 'V').charAt(0).toUpperCase() }}
                                </span>
                            </div>

                            <div class="flex-1 min-w-0 space-y-2" v-if="canManageClinic">
                                <input
                                    ref="fileInput"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    @change="onLogoSelected"
                                    class="block w-full text-xs text-stone-600 file:me-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer"
                                />
                                <p v-if="logoForm.errors.logo" class="text-xs text-rose-600 font-medium">
                                    {{ logoForm.errors.logo }}
                                </p>
                                <p class="text-[11px] text-stone-400">
                                    {{ $t('PNG, JPG, or WEBP up to 2MB.') }}
                                </p>
                            </div>
                        </div>

                        <div v-if="canManageClinic" class="flex items-center gap-2 pt-2 border-t border-stone-100">
                            <button
                                v-if="logoForm.logo"
                                type="button"
                                @click="submitLogo"
                                :disabled="logoForm.processing"
                                class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold transition"
                            >
                                {{ logoForm.processing ? $t('Uploading...') : $t('Save Logo') }}
                            </button>

                            <button
                                v-if="clinicSettings.logo_url"
                                type="button"
                                @click="removeLogo"
                                class="px-3.5 py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-semibold transition"
                            >
                                {{ $t('Remove Logo') }}
                            </button>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-bold text-stone-900">{{ $t('Plan & Storage') }}</h2>
                            <span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold uppercase">
                                {{ clinicSettings.plan }}
                            </span>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-xs text-stone-600">
                                <span>{{ $t('Media & Branding Storage') }}</span>
                                <span class="font-bold text-stone-900">
                                    {{ clinicSettings.storage_used_formatted }} / {{ clinicSettings.storage_limit_formatted }}
                                </span>
                            </div>
                            <div class="w-full h-2 bg-stone-100 rounded-full overflow-hidden">
                                <div
                                    class="h-full bg-emerald-600 rounded-full transition-all"
                                    :style="{ width: Math.min(100, clinicSettings.storage_usage_percentage || 0) + '%' }"
                                />
                            </div>
                            <p class="text-[11px] text-stone-400">
                                {{ clinicSettings.storage_usage_percentage }}% {{ $t('used') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Settings Form -->
                <form @submit.prevent="submitProfile" class="lg:col-span-2 space-y-6">
                    <!-- Identity & Contact -->
                    <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 space-y-4">
                        <h2 class="text-sm font-bold text-stone-900 border-b border-stone-100 pb-3">
                            {{ $t('Clinic Identity & Contact') }}
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-stone-700 mb-1">
                                    {{ $t('Clinic Name') }} *
                                </label>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    :disabled="!canManageClinic"
                                    required
                                    class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50"
                                />
                                <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Phone Number') }}</label>
                                <input v-model="form.phone" type="text" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Clinic Email') }}</label>
                                <input v-model="form.email" type="email" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Website') }}</label>
                                <input v-model="form.website" type="url" placeholder="https://example.com" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Veterinary License Number') }}</label>
                                <input v-model="form.license_number" type="text" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Tax ID / Registration') }}</label>
                                <input v-model="form.tax_id" type="text" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Clinic Address') }}</label>
                                <textarea v-model="form.address" rows="2" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>
                        </div>
                    </div>

                    <!-- Regional & Clinical Defaults -->
                    <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 space-y-4">
                        <h2 class="text-sm font-bold text-stone-900 border-b border-stone-100 pb-3">
                            {{ $t('Regional & Clinical Defaults') }}
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Timezone') }}</label>
                                <SearchableSelect
                                    v-model="form.timezone"
                                    :options="timezones"
                                    :disabled="!canManageClinic"
                                    :search-placeholder="$t('Search timezone...')"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Default Currency') }}</label>
                                <SearchableSelect
                                    v-model="form.currency"
                                    :options="currencies"
                                    :disabled="!canManageClinic"
                                    :search-placeholder="$t('Search currency...')"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Weight Unit') }}</label>
                                <SearchableSelect
                                    v-model="form.weight_unit"
                                    :options="[
                                        { value: 'kg', label: trans('Kilograms (kg)') },
                                        { value: 'lb', label: trans('Pounds (lb)') },
                                    ]"
                                    :disabled="!canManageClinic"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Temperature Unit') }}</label>
                                <SearchableSelect
                                    v-model="form.temperature_unit"
                                    :options="[
                                        { value: 'C', label: trans('Celsius (°C)') },
                                        { value: 'F', label: trans('Fahrenheit (°F)') },
                                    ]"
                                    :disabled="!canManageClinic"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('Default Clinic Language') }}</label>
                                <SearchableSelect
                                    v-model="form.default_locale"
                                    :options="[
                                        { value: 'en', label: trans('English') },
                                        { value: 'ar', label: trans('Arabic') },
                                    ]"
                                    :disabled="!canManageClinic"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-stone-700 mb-1">{{ $t('PDF Report Footer Note') }}</label>
                                <input v-model="form.pdf_footer_note" type="text" :disabled="!canManageClinic" class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:ring-emerald-500 disabled:bg-stone-50" />
                            </div>
                        </div>
                    </div>

                    <!-- Clinical Workflow & Notifications -->
                    <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 space-y-4">
                        <h2 class="text-sm font-bold text-stone-900 border-b border-stone-100 pb-3">
                            {{ $t('Workflow & Notification Preferences') }}
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.require_pin_to_sign" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Require Doctor PIN to Sign Visits') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.auto_deduct_inventory" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Auto-Deduct Inventory on Dose') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.allow_negative_stock" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Allow Negative Stock Override') }}</span>
                            </label>

                            <div class="p-3 rounded-xl border border-stone-200 bg-stone-50/50 flex items-center justify-between gap-2">
                                <span class="font-medium text-stone-800">{{ $t('Low Stock Alert Threshold') }}</span>
                                <input v-model="form.low_stock_threshold" type="number" min="0" step="0.0001" :disabled="!canManageClinic" class="w-24 rounded-lg border border-stone-200 px-2 py-1 text-xs text-stone-900 font-mono" />
                            </div>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.notify_on_emergency_triage" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Alert on Emergency Triage') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.notify_on_low_stock" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Alert on Low Pharmacy Stock') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.notify_on_visit_signed" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Alert When Visit is Signed') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.notify_on_medication_due" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Alert on Scheduled Medication Doses') }}</span>
                            </label>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-stone-200 bg-stone-50/50 cursor-pointer">
                                <input v-model="form.notify_on_care_plan_due" type="checkbox" :disabled="!canManageClinic" class="rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-medium text-stone-800">{{ $t('Alert on Daily Care Plan Tasks') }}</span>
                            </label>

                            <div class="p-3 rounded-xl border border-stone-200 bg-stone-50/50 flex items-center justify-between gap-2">
                                <span class="font-medium text-stone-800">{{ $t('Remind Before Dose (Minutes)') }}</span>
                                <input v-model.number="form.medication_reminder_lead_minutes" type="number" min="1" max="120" :disabled="!canManageClinic" class="w-20 rounded-lg border border-stone-200 px-2 py-1 text-xs text-stone-900 font-mono" />
                            </div>
                        </div>

                        <!-- Configurable Shift Digest Reminder Times -->
                        <div class="p-4 rounded-xl border border-stone-200 bg-stone-50/50 space-y-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div>
                                    <span class="font-bold text-stone-800 block">{{ $t('Daily Shift Reminder Times') }}</span>
                                    <span class="text-[11px] text-stone-500">{{ $t('Optional times to send a summary of pending or overdue doses (max 6).') }}</span>
                                </div>
                                <div v-if="canManageClinic" class="flex items-center gap-2">
                                    <input
                                        v-model="newReminderTime"
                                        type="time"
                                        class="rounded-lg border border-stone-200 bg-white px-2.5 py-1 text-xs font-mono text-stone-900"
                                    />
                                    <button
                                        type="button"
                                        @click="addReminderTime"
                                        :disabled="!newReminderTime || form.medication_reminder_times.length >= 6"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-40 transition"
                                    >
                                        {{ $t('+ Add Time') }}
                                    </button>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <span
                                    v-for="time in form.medication_reminder_times"
                                    :key="time"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-stone-200 text-xs font-mono font-bold text-stone-800"
                                >
                                    <span>{{ time }}</span>
                                    <button
                                        v-if="canManageClinic"
                                        type="button"
                                        @click="removeReminderTime(time)"
                                        :aria-label="$t('Remove time')"
                                        class="text-stone-400 hover:text-rose-600 font-bold"
                                    >
                                        &times;
                                    </button>
                                </span>
                                <span v-if="form.medication_reminder_times.length === 0" class="text-[11px] text-stone-400">
                                    {{ $t('No shift summary times configured (only pre-dose alerts will be sent).') }}
                                </span>
                            </div>
                            <p v-if="form.errors.medication_reminder_times" class="text-xs text-rose-600 font-semibold">
                                {{ form.errors.medication_reminder_times }}
                            </p>
                        </div>
                    </div>

                    <div v-if="canManageClinic" class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition"
                        >
                            {{ form.processing ? $t('Saving...') : $t('Save Clinic Settings') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref, watch } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    clinicSettings: {
        type: Object,
        required: true,
    },
    canManageClinic: {
        type: Boolean,
        default: false,
    },
    timezones: {
        type: Array,
        default: () => ['UTC'],
    },
    currencies: {
        type: Array,
        default: () => ['USD', 'EGP', 'SAR', 'AED', 'EUR', 'GBP'],
    },
});

const buildFormData = (s) => ({
    name: s.name || '',
    phone: s.phone || '',
    email: s.email || '',
    address: s.address || '',
    website: s.website || '',
    license_number: s.license_number || '',
    tax_id: s.tax_id || '',
    pdf_footer_note: s.pdf_footer_note || '',
    timezone: s.timezone || 'UTC',
    currency: s.currency || 'USD',
    weight_unit: s.weight_unit || 'kg',
    temperature_unit: s.temperature_unit || 'C',
    default_locale: s.default_locale || 'en',
    require_pin_to_sign: Boolean(s.require_pin_to_sign),
    auto_deduct_inventory: s.auto_deduct_inventory !== undefined ? Boolean(s.auto_deduct_inventory) : true,
    allow_negative_stock: Boolean(s.allow_negative_stock),
    low_stock_threshold: s.low_stock_threshold ?? String(s.default_low_stock_threshold ?? '5.0000'),
    notify_on_emergency_triage: s.notify_on_emergency_triage !== undefined ? Boolean(s.notify_on_emergency_triage) : true,
    notify_on_low_stock: s.notify_on_low_stock !== undefined ? Boolean(s.notify_on_low_stock) : true,
    notify_on_visit_signed: s.notify_on_visit_signed !== undefined ? Boolean(s.notify_on_visit_signed) : true,
    notify_on_medication_due: s.notify_on_medication_due !== undefined ? Boolean(s.notify_on_medication_due) : true,
    notify_on_care_plan_due: s.notify_on_care_plan_due !== undefined ? Boolean(s.notify_on_care_plan_due) : true,
    medication_reminder_lead_minutes: Number(s.medication_reminder_lead_minutes ?? 5),
    medication_reminder_times: Array.isArray(s.medication_reminder_times) ? [...s.medication_reminder_times] : ['08:00', '18:00'],
});

const newReminderTime = ref('');
const addReminderTime = () => {
    const val = (newReminderTime.value || '').trim();
    if (!val || form.medication_reminder_times.includes(val) || form.medication_reminder_times.length >= 6) {
        return;
    }
    form.medication_reminder_times = [...form.medication_reminder_times, val].sort();
    newReminderTime.value = '';
};
const removeReminderTime = (time) => {
    form.medication_reminder_times = form.medication_reminder_times.filter((t) => t !== time);
};

const form = useForm(buildFormData(props.clinicSettings));

watch(
    () => props.clinicSettings,
    (next) => {
        Object.assign(form, buildFormData(next));
    },
    { deep: true }
);

const logoForm = useForm({
    logo: null,
});

const logoPreview = ref(null);
const fileInput = ref(null);

const revokePreview = () => {
    if (logoPreview.value) {
        URL.revokeObjectURL(logoPreview.value);
        logoPreview.value = null;
    }
};

const submitProfile = () => {
    if (!props.canManageClinic) {
        return;
    }

    form.put('/portal/settings/clinic', {
        preserveScroll: true,
    });
};

const onLogoSelected = (event) => {
    const file = event.target.files?.[0];
    if (!file) {
        return;
    }

    revokePreview();
    logoForm.logo = file;
    logoPreview.value = URL.createObjectURL(file);
};

const submitLogo = () => {
    if (!props.canManageClinic || !logoForm.logo) {
        return;
    }

    logoForm.post('/portal/settings/clinic/logo', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            logoForm.reset();
            revokePreview();
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
};

const removeLogo = () => {
    if (!props.canManageClinic) {
        return;
    }

    router.delete('/portal/settings/clinic/logo', {
        preserveScroll: true,
        onSuccess: () => {
            revokePreview();
        },
    });
};
</script>
