<template>
    <ClinicLayout :title="$t('Suppliers')">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Suppliers') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Manage pharmaceutical distributors and clinic vendors for purchase invoicing.') }}
                    </p>
                </div>

                <button
                    v-if="canManageBilling"
                    type="button"
                    @click="openCreate"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('Add Supplier') }}
                </button>
            </div>

            <!-- Search Bar -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 shadow-2xs flex flex-col sm:flex-row gap-3">
                <input
                    v-model="searchQuery"
                    type="search"
                    :placeholder="$t('Search suppliers by name, contact, phone, or tax number...')"
                    class="flex-1 rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    @keydown.enter.prevent="applySearch"
                />
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="applySearch"
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-stone-900 text-white hover:bg-stone-800 transition"
                    >
                        {{ $t('Search') }}
                    </button>
                    <button
                        v-if="filters.search"
                        type="button"
                        @click="clearSearch"
                        class="px-3 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
                    >
                        {{ $t('Clear') }}
                    </button>
                </div>
            </div>

            <!-- Suppliers DataTable -->
            <DataTable
                :columns="columns"
                :rows="suppliers"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'name'"
                :sort-dir="filters.sort_dir || 'asc'"
                :empty-text="$t('No suppliers found. Add your first supplier to get started.')"
                compact
                @sort="handleSort"
            >
                <template #cell-name="{ row: sup }">
                    <div class="font-bold text-stone-900">
                        {{ sup.name }}
                        <span v-if="sup.address" class="block text-[11px] font-normal text-stone-400 truncate max-w-xs">
                            {{ sup.address }}
                        </span>
                    </div>
                </template>

                <template #cell-phone="{ row: sup }">
                    <span class="font-mono text-stone-700">{{ sup.phone || '—' }}</span>
                </template>

                <template #cell-tax_number="{ row: sup }">
                    <span class="font-mono text-stone-600">{{ sup.tax_number || '—' }}</span>
                </template>

                <template #cell-actions="{ row: sup }">
                    <div class="space-x-2 rtl:space-x-reverse whitespace-nowrap">
                        <button
                            type="button"
                            @click="openEdit(sup)"
                            class="text-emerald-700 font-bold hover:underline"
                        >
                            {{ $t('Edit') }}
                        </button>
                        <button
                            type="button"
                            @click="archiveSupplier(sup)"
                            class="text-rose-600 font-bold hover:underline"
                        >
                            {{ $t('Archive') }}
                        </button>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- Create / Edit Supplier Modal -->
        <div
            v-if="isModalOpen"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isModalOpen = false"
        >
            <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ editingSupplier ? $t('Edit Supplier') : $t('Add Supplier') }}
                </h3>
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="sup_name" class="block text-xs font-bold text-stone-700">{{ $t('Supplier Name') }} *</label>
                        <input id="sup_name" v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.name }}</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="sup_contact" class="block text-xs font-bold text-stone-700">{{ $t('Contact Person') }}</label>
                            <input id="sup_contact" v-model="form.contact_person" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        </div>
                        <div>
                            <label for="sup_phone" class="block text-xs font-bold text-stone-700">{{ $t('Phone') }}</label>
                            <input id="sup_phone" v-model="form.phone" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="sup_email" class="block text-xs font-bold text-stone-700">{{ $t('Email') }}</label>
                            <input id="sup_email" v-model="form.email" type="email" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                            <p v-if="form.errors.email" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.email }}</p>
                        </div>
                        <div>
                            <label for="sup_tax_number" class="block text-xs font-bold text-stone-700">{{ $t('Tax Number') }}</label>
                            <input id="sup_tax_number" v-model="form.tax_number" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                        </div>
                    </div>
                    <div>
                        <label for="sup_address" class="block text-xs font-bold text-stone-700">{{ $t('Address') }}</label>
                        <input id="sup_address" v-model="form.address" type="text" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                    </div>
                    <div>
                        <label for="sup_notes" class="block text-xs font-bold text-stone-700">{{ $t('Notes') }}</label>
                        <textarea id="sup_notes" v-model="form.notes" rows="2" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                            {{ form.processing ? $t('Saving...') : $t('Save Supplier') }}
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
    suppliers: { type: Array, default: () => [] },
    pagination: { type: Object, default: null },
    filters: { type: Object, default: () => ({ search: '', sort_by: 'name', sort_dir: 'asc' }) },
    canManageBilling: { type: Boolean, default: false },
});

const columns = computed(() => {
    const cols = [
        { key: 'name', label: trans('Supplier Name'), sortable: true },
        { key: 'contact_person', label: trans('Contact Person'), sortable: true },
        { key: 'phone', label: trans('Phone'), sortable: true },
        { key: 'email', label: trans('Email'), sortable: true },
        { key: 'tax_number', label: trans('Tax Number'), sortable: true },
    ];
    if (props.canManageBilling) {
        cols.push({ key: 'actions', label: trans('Actions'), align: 'end' });
    }
    return cols;
});

const searchQuery = ref(props.filters?.search || '');
const isModalOpen = ref(false);
const editingSupplier = ref(null);

const form = useForm({
    name: '',
    contact_person: '',
    phone: '',
    email: '',
    address: '',
    tax_number: '',
    notes: '',
});

const navigateWith = (overrides = {}) => {
    const params = {
        search: searchQuery.value || undefined,
        sort_by: props.filters?.sort_by || undefined,
        sort_dir: props.filters?.sort_dir || undefined,
        ...overrides,
    };
    router.get('/portal/suppliers', params, {
        preserveState: true,
        preserveScroll: true,
    });
};

const applySearch = () => navigateWith();

const clearSearch = () => {
    searchQuery.value = '';
    navigateWith({ search: undefined });
};

const handleSort = ({ key, dir }) => navigateWith({ sort_by: key, sort_dir: dir });

const openCreate = () => {
    editingSupplier.value = null;
    form.reset();
    form.clearErrors();
    isModalOpen.value = true;
};

const openEdit = (sup) => {
    editingSupplier.value = sup;
    form.clearErrors();
    form.name = sup.name || '';
    form.contact_person = sup.contact_person || '';
    form.phone = sup.phone || '';
    form.email = sup.email || '';
    form.address = sup.address || '';
    form.tax_number = sup.tax_number || '';
    form.notes = sup.notes || '';
    isModalOpen.value = true;
};

const submit = () => {
    if (editingSupplier.value) {
        form.put(`/portal/suppliers/${editingSupplier.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
        return;
    }

    form.post('/portal/suppliers', {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
};

const archiveSupplier = (sup) => {
    router.delete(`/portal/suppliers/${sup.id}`, { preserveScroll: true });
};
</script>
