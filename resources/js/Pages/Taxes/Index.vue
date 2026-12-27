<template>
    <ClinicLayout :title="$t('Taxes')">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                        {{ $t('Taxes') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-stone-500 mt-0.5">
                        {{ $t('Configure tax rates for sales and purchase invoices.') }}
                    </p>
                </div>

                <button
                    v-if="canManageBilling"
                    type="button"
                    @click="openCreate"
                    class="self-start sm:self-auto px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                >
                    + {{ $t('Add Tax') }}
                </button>
            </div>

            <!-- Scope Filter Pills -->
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="opt in scopeFilterOptions"
                    :key="opt.value"
                    type="button"
                    @click="applyScope(opt.value)"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition border"
                    :class="
                        activeScope === opt.value
                            ? 'bg-emerald-600 text-white border-emerald-600'
                            : 'bg-white text-stone-600 border-stone-200 hover:bg-stone-50'
                    "
                >
                    {{ $t(opt.label) }}
                </button>
            </div>

            <!-- Taxes DataTable -->
            <DataTable
                :columns="columns"
                :rows="taxes"
                :pagination="pagination"
                :sort-by="filters.sort_by || 'is_active'"
                :sort-dir="filters.sort_dir || 'desc'"
                :empty-text="$t('No tax rules found.')"
                compact
                @sort="handleSort"
            >
                <template #cell-name="{ row: tax }">
                    <span class="font-bold text-stone-900">{{ tax.name }}</span>
                </template>

                <template #cell-rate="{ row: tax }">
                    <span class="font-mono font-bold text-emerald-700">{{ tax.rate }}%</span>
                </template>

                <template #cell-scope="{ row: tax }">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-stone-100 text-stone-700">
                        {{ scopeLabel(tax.scope) }}
                    </span>
                </template>

                <template #cell-is_active="{ row: tax }">
                    <span
                        class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                        :class="tax.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500'"
                    >
                        {{ tax.is_active ? $t('Active') : $t('Inactive') }}
                    </span>
                </template>

                <template #cell-actions="{ row: tax }">
                    <div class="space-x-2 rtl:space-x-reverse whitespace-nowrap">
                        <button
                            type="button"
                            @click="openEdit(tax)"
                            class="text-emerald-700 font-bold hover:underline"
                        >
                            {{ $t('Edit') }}
                        </button>
                        <button
                            type="button"
                            @click="archiveTax(tax)"
                            class="text-rose-600 font-bold hover:underline"
                        >
                            {{ $t('Archive') }}
                        </button>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- Create / Edit Tax Modal -->
        <div
            v-if="isModalOpen"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="isModalOpen = false"
        >
            <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
                <h3 class="text-base font-extrabold text-stone-900">
                    {{ editingTax ? $t('Edit Tax') : $t('Add Tax') }}
                </h3>
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="tax_name" class="block text-xs font-bold text-stone-700">{{ $t('Tax Name') }} *</label>
                        <input id="tax_name" v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.name }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="tax_rate" class="block text-xs font-bold text-stone-700">{{ $t('Rate (%)') }} *</label>
                            <input id="tax_rate" v-model="form.rate" type="number" step="0.01" min="0" max="100" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                            <p v-if="form.errors.rate" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.rate }}</p>
                        </div>
                        <div>
                            <label for="tax_scope" class="block text-xs font-bold text-stone-700">{{ $t('Scope') }}</label>
                            <select id="tax_scope" v-model="form.scope" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs">
                                <option value="both">{{ $t('Sales & Purchases') }}</option>
                                <option value="sales">{{ $t('Sales Only') }}</option>
                                <option value="purchases">{{ $t('Purchases Only') }}</option>
                            </select>
                        </div>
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
                            {{ form.processing ? $t('Saving...') : $t('Save Tax') }}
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
    taxes: { type: Array, default: () => [] },
    pagination: { type: Object, default: null },
    filters: { type: Object, default: () => ({ scope: 'all', sort_by: 'is_active', sort_dir: 'desc' }) },
    canManageBilling: { type: Boolean, default: false },
});

const activeScope = computed(() => props.filters?.scope || 'all');

const scopeFilterOptions = [
    { value: 'all', label: 'All' },
    { value: 'both', label: 'Sales & Purchases' },
    { value: 'sales', label: 'Sales Only' },
    { value: 'purchases', label: 'Purchases Only' },
];

const columns = computed(() => {
    const cols = [
        { key: 'name', label: trans('Tax Name'), sortable: true },
        { key: 'rate', label: trans('Rate (%)'), sortable: true },
        { key: 'scope', label: trans('Scope'), sortable: true },
        { key: 'is_active', label: trans('Status'), sortable: true },
    ];
    if (props.canManageBilling) {
        cols.push({ key: 'actions', label: trans('Actions'), align: 'end' });
    }
    return cols;
});

const navigateWith = (overrides = {}) => {
    router.get(
        '/portal/taxes',
        {
            scope: activeScope.value !== 'all' ? activeScope.value : undefined,
            sort_by: props.filters?.sort_by || undefined,
            sort_dir: props.filters?.sort_dir || undefined,
            ...overrides,
        },
        { preserveState: true, preserveScroll: true }
    );
};

const applyScope = (scope) => navigateWith({ scope: scope !== 'all' ? scope : undefined });
const handleSort = ({ key, dir }) => navigateWith({ sort_by: key, sort_dir: dir });

const isModalOpen = ref(false);
const editingTax = ref(null);

const form = useForm({
    name: '',
    rate: '14.00',
    scope: 'both',
    is_active: true,
});

const openCreate = () => {
    editingTax.value = null;
    form.reset();
    form.clearErrors();
    form.rate = '14.00';
    form.scope = 'both';
    form.is_active = true;
    isModalOpen.value = true;
};

const openEdit = (tax) => {
    editingTax.value = tax;
    form.clearErrors();
    form.name = tax.name;
    form.rate = tax.rate;
    form.scope = tax.scope || 'both';
    form.is_active = Boolean(tax.is_active);
    isModalOpen.value = true;
};

const submit = () => {
    if (editingTax.value) {
        form.put(`/portal/taxes/${editingTax.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
        return;
    }

    form.post('/portal/taxes', {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
};

const archiveTax = (tax) => {
    router.delete(`/portal/taxes/${tax.id}`, { preserveScroll: true });
};

const SCOPE_MAP = {
    both: 'Sales & Purchases',
    sales: 'Sales Only',
    purchases: 'Purchases Only',
};

const scopeLabel = (scope) => (SCOPE_MAP[scope] ? trans(SCOPE_MAP[scope]) : scope);
</script>
