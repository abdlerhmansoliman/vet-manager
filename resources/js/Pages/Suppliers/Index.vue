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

                <Link
                    v-if="canManageBilling"
                    href="/portal/suppliers/create"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('Add Supplier') }}
                </Link>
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
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
                        <Link
                            :href="`/portal/suppliers/${sup.id}/edit`"
                            class="text-emerald-700 font-bold hover:underline"
                        >
                            {{ $t('Edit') }}
                        </Link>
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
    </ClinicLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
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

const archiveSupplier = (sup) => {
    router.delete(`/portal/suppliers/${sup.id}`, { preserveScroll: true });
};
</script>
