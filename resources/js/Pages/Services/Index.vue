<template>
    <ClinicLayout :title="$t('Services & Pricing')">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Services & Pricing') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Configure clinical procedures, follow-up services, and default fees (0.00 appears as Free / Included on invoices).') }}
                    </p>
                </div>

                <button
                    v-if="canManageServices"
                    type="button"
                    @click="openCreate"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('Add Clinic Service') }}
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-100 text-xs">
                        <thead class="bg-stone-50 text-stone-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ $t('Service Name') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Code') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Category') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Default Price') }}</th>
                                <th class="px-4 py-3 text-start">{{ $t('Status') }}</th>
                                <th v-if="canManageServices" class="px-4 py-3 text-end">{{ $t('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="srv in services" :key="srv.id" class="hover:bg-stone-50/70">
                                <td class="px-4 py-3 font-bold text-stone-900">{{ srv.name }}</td>
                                <td class="px-4 py-3 font-mono text-stone-500">{{ srv.code || '—' }}</td>
                                <td class="px-4 py-3 text-stone-700">{{ categoryLabel(srv.category) }}</td>
                                <td class="px-4 py-3 font-mono font-bold">
                                    <span v-if="Number(srv.default_price) > 0" class="text-emerald-700">
                                        {{ srv.default_price }} {{ currency }}
                                    </span>
                                    <span v-else class="px-2 py-0.5 rounded-md bg-stone-100 text-stone-600">
                                        {{ $t('Free / Included') }} (0.00)
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                                        :class="srv.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500'"
                                    >
                                        {{ srv.is_active ? $t('Active') : $t('Inactive') }}
                                    </span>
                                </td>
                                <td v-if="canManageServices" class="px-4 py-3 text-end space-x-2 rtl:space-x-reverse">
                                    <button
                                        type="button"
                                        @click="openEdit(srv)"
                                        class="text-emerald-700 font-bold hover:underline"
                                    >
                                        {{ $t('Edit') }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="archiveService(srv)"
                                        class="text-rose-600 font-bold hover:underline"
                                    >
                                        {{ $t('Archive') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Create / Edit Service Modal -->
        <div
            v-if="isModalOpen"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ editingService ? $t('Edit Clinic Service') : $t('Add Clinic Service') }}
                </h3>
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="srv_name" class="block text-xs font-bold text-stone-700">{{ $t('Service Name') }} *</label>
                        <input id="srv_name" v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.name }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="srv_code" class="block text-xs font-bold text-stone-700">{{ $t('Code') }}</label>
                            <input id="srv_code" v-model="form.code" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                        </div>
                        <div>
                            <label for="srv_price" class="block text-xs font-bold text-stone-700">{{ $t('Default Price') }} *</label>
                            <input id="srv_price" v-model="form.default_price" type="number" step="0.01" min="0" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                        </div>
                    </div>
                    <div>
                        <label for="srv_category" class="block text-xs font-bold text-stone-700">{{ $t('Category') }}</label>
                        <select id="srv_category" v-model="form.category" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs">
                            <option value="wound_care">{{ $t('Wound Care / Dressing') }}</option>
                            <option value="clinical_check">{{ $t('Clinical Check') }}</option>
                            <option value="follow_up">{{ $t('Follow-up Exam') }}</option>
                            <option value="surgery">{{ $t('Surgery / Suturing') }}</option>
                            <option value="suture_removal">{{ $t('Suture Removal') }}</option>
                            <option value="lab_sample">{{ $t('Lab Sample') }}</option>
                            <option value="imaging">{{ $t('Ultrasound / Imaging') }}</option>
                            <option value="vaccination">{{ $t('Vaccination') }}</option>
                            <option value="other">{{ $t('Other') }}</option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-semibold text-stone-700 cursor-pointer">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-stone-300 text-emerald-600" />
                        <span>{{ $t('Active') }}</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ form.processing ? $t('Saving...') : $t('Save Service') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';

defineProps({
    services: { type: Array, default: () => [] },
    currency: { type: String, default: 'USD' },
    canManageServices: { type: Boolean, default: false },
});

const isModalOpen = ref(false);
const editingService = ref(null);

const form = useForm({
    name: '',
    code: '',
    category: 'wound_care',
    default_price: '0.00',
    is_active: true,
});

const openCreate = () => {
    editingService.value = null;
    form.reset();
    form.clearErrors();
    form.category = 'wound_care';
    form.default_price = '0.00';
    form.is_active = true;
    isModalOpen.value = true;
};

const openEdit = (srv) => {
    editingService.value = srv;
    form.clearErrors();
    form.name = srv.name;
    form.code = srv.code || '';
    form.category = srv.category || 'other';
    form.default_price = srv.default_price || '0.00';
    form.is_active = Boolean(srv.is_active);
    isModalOpen.value = true;
};

const submit = () => {
    if (editingService.value) {
        form.put(`/portal/services/${editingService.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
        return;
    }

    form.post('/portal/services', {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
};

const archiveService = (srv) => {
    router.delete(`/portal/services/${srv.id}`, { preserveScroll: true });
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
</script>
