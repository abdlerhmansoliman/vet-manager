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

            <DataTable
                :columns="columns"
                :rows="services"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'is_active'"
                :sort-dir="filters.sort_dir || 'desc'"
                compact
                @sort="handleSort"
            >
                <template #cell-name="{ row: srv }">
                    <span class="font-bold text-stone-900">{{ srv.name }}</span>
                </template>

                <template #cell-code="{ row: srv }">
                    <span class="font-mono text-stone-500">{{ srv.code || '—' }}</span>
                </template>

                <template #cell-category="{ row: srv }">
                    <span class="text-stone-700">{{ categoryLabel(srv.category) }}</span>
                </template>

                <template #cell-default_price="{ row: srv }">
                    <span v-if="Number(srv.default_price) > 0" class="font-mono font-bold text-emerald-700">
                        {{ srv.default_price }} {{ currency }}
                    </span>
                    <span v-else class="px-2 py-0.5 rounded-md bg-stone-100 text-stone-600 font-mono font-bold">
                        {{ $t('Free / Included') }} (0.00)
                    </span>
                </template>

                <template #cell-tax_name="{ row: srv }">
                    <span v-if="srv.tax_name" class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 text-[11px] font-bold border border-amber-200">
                        {{ srv.tax_name }} ({{ srv.tax_type === 'fixed' ? `${srv.tax_rate} ${currency}` : `${srv.tax_rate}%` }})
                    </span>
                    <span v-else class="text-stone-400">—</span>
                </template>

                <template #cell-is_active="{ row: srv }">
                    <span
                        class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                        :class="srv.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500'"
                    >
                        {{ srv.is_active ? $t('Enabled') : $t('Inactive') }}
                    </span>
                </template>

                <template #cell-actions="{ row: srv }">
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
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
                    </div>
                </template>
            </DataTable>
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
                    <div>
                        <label for="srv_tax" class="block text-xs font-bold text-stone-700">{{ $t('Default Tax') }}</label>
                        <select id="srv_tax" v-model="form.tax_id" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs">
                            <option value="">{{ $t('No Tax (0%)') }}</option>
                            <option v-for="t in taxes" :key="t.id" :value="t.id">
                                {{ t.name }} ({{ t.type === 'fixed' ? `${t.rate} ${currency}` : `${t.rate}%` }})
                            </option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-semibold text-stone-700 cursor-pointer">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-stone-300 text-emerald-600" />
                        <span>{{ $t('Enabled') }}</span>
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
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import DataTable from '@/Components/DataTable.vue';

const props = defineProps({
    services: { type: Array, default: () => [] },
    taxes: { type: Array, default: () => [] },
    pagination: { type: Object, default: null },
    filters: { type: Object, default: () => ({ search: '', sort_by: 'is_active', sort_dir: 'desc' }) },
    currency: { type: String, default: 'USD' },
    canManageServices: { type: Boolean, default: false },
});

const columns = computed(() => {
    const cols = [
        { key: 'name', label: trans('Service Name'), sortable: true },
        { key: 'code', label: trans('Code'), sortable: true },
        { key: 'category', label: trans('Category'), sortable: true },
        { key: 'default_price', label: trans('Default Price'), sortable: true },
        { key: 'tax_name', label: trans('Tax') },
        { key: 'is_active', label: trans('Status'), sortable: true },
    ];
    if (props.canManageServices) {
        cols.push({ key: 'actions', label: trans('Actions'), align: 'end' });
    }
    return cols;
});

const handleSort = ({ key, dir }) => {
    router.get(
        '/portal/services',
        {
            search: props.filters?.search || undefined,
            sort_by: key,
            sort_dir: dir,
        },
        { preserveState: true, preserveScroll: true }
    );
};

const isModalOpen = ref(false);
const editingService = ref(null);

const defaultFormValues = () => ({
    name: '',
    code: '',
    category: 'wound_care',
    default_price: '0.00',
    tax_id: '',
    is_active: true,
});

const form = useForm(defaultFormValues);

const openCreate = () => {
    editingService.value = null;
    form.reset();
    form.clearErrors();
    isModalOpen.value = true;
};

const openEdit = (srv) => {
    editingService.value = srv;
    form.clearErrors();
    form.name = srv.name;
    form.code = srv.code || '';
    form.category = srv.category || 'other';
    form.default_price = srv.default_price || '0.00';
    form.tax_id = srv.tax_id || '';
    form.is_active = Boolean(srv.is_active);
    isModalOpen.value = true;
};

const submit = () => {
    const onSuccess = () => {
        form.reset();
        editingService.value = null;
        isModalOpen.value = false;
    };

    if (editingService.value) {
        form.put(`/portal/services/${editingService.value.id}`, {
            preserveScroll: true,
            onSuccess,
        });
        return;
    }

    form.post('/portal/services', {
        preserveScroll: true,
        onSuccess,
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
