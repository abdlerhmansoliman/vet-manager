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

                <template #cell-type="{ row: tax }">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-stone-100 text-stone-700">
                        {{ tax.type === 'fixed' ? $t('Fixed Amount') : $t('Percentage') }}
                    </span>
                </template>

                <template #cell-rate="{ row: tax }">
                    <span class="font-bold text-emerald-700 tabular-nums" dir="ltr">
                        {{ tax.type === 'fixed' ? `${tax.rate} ${currency}` : `${tax.rate}%` }}
                    </span>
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
                        {{ tax.is_active ? $t('Enabled') : $t('Inactive') }}
                    </span>
                </template>

                <template #cell-actions="{ row: tax }">
                    <div class="inline-flex items-center justify-end gap-3 whitespace-nowrap">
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
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div
                class="fixed inset-0 bg-stone-900/50 backdrop-blur-xs"
                @click="isModalOpen = false"
            ></div>
            <div class="relative z-10 w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-5">
                <h3 class="text-lg font-bold text-stone-900">
                    {{ editingTax ? $t('Edit Tax') : $t('Add Tax') }}
                </h3>
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="tax_name" class="block text-sm font-semibold text-stone-700">{{ $t('Tax Name') }} *</label>
                        <input id="tax_name" v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20" />
                        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.name }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="tax_type" class="block text-sm font-semibold text-stone-700">{{ $t('Type') }}</label>
                            <select id="tax_type" v-model="form.type" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                                <option value="percentage">{{ $t('Percentage') }} (%)</option>
                                <option value="fixed">{{ $t('Fixed Amount') }} ({{ currency }})</option>
                            </select>
                        </div>
                        <div>
                            <label for="tax_rate" class="block text-sm font-semibold text-stone-700">
                                {{ form.type === 'fixed' ? $t('Amount') : $t('Rate (%)') }} *
                            </label>
                            <input
                                id="tax_rate"
                                :value="form.rate"
                                @keydown="blockInvalidNumericKey($event)"
                                @input="form.rate = sanitizeNumericValue($event.target.value, { maxDecimals: 2 })"
                                type="text"
                                inputmode="decimal"
                                dir="ltr"
                                required
                                class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm tabular-nums text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                            />
                            <p v-if="form.errors.rate" class="text-xs text-rose-600 mt-1 font-semibold">{{ form.errors.rate }}</p>
                        </div>
                    </div>
                    <div>
                        <label for="tax_scope" class="block text-sm font-semibold text-stone-700">{{ $t('Scope') }}</label>
                        <select id="tax_scope" v-model="form.scope" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                            <option value="both">{{ $t('Sales & Purchases') }}</option>
                            <option value="sales">{{ $t('Sales Only') }}</option>
                            <option value="purchases">{{ $t('Purchases Only') }}</option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2.5 text-sm font-semibold text-stone-700 cursor-pointer">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-stone-300 text-emerald-600" />
                        <span>{{ $t('Enabled') }}</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="isModalOpen = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-stone-600 bg-stone-100 hover:bg-stone-200 transition">
                            {{ $t('Cancel') }}
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition">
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
import { blockInvalidNumericKey, sanitizeNumericValue } from '@/utils/numericInput';

const props = defineProps({
    taxes: { type: Array, default: () => [] },
    pagination: { type: Object, default: null },
    filters: { type: Object, default: () => ({ scope: 'all', sort_by: 'is_active', sort_dir: 'desc' }) },
    currency: { type: String, default: 'USD' },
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
        { key: 'type', label: trans('Type'), sortable: true },
        { key: 'rate', label: trans('Value'), sortable: true },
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

const defaultFormValues = () => ({
    name: '',
    type: 'percentage',
    rate: '',
    scope: 'both',
    is_active: true,
});

const form = useForm(defaultFormValues);

const openCreate = () => {
    editingTax.value = null;
    form.reset();
    form.clearErrors();
    isModalOpen.value = true;
};

const openEdit = (tax) => {
    editingTax.value = tax;
    form.clearErrors();
    form.name = tax.name;
    form.type = tax.type || 'percentage';
    form.rate = tax.rate;
    form.scope = tax.scope || 'both';
    form.is_active = Boolean(tax.is_active);
    isModalOpen.value = true;
};

const submit = () => {
    const onSuccess = () => {
        form.reset();
        editingTax.value = null;
        isModalOpen.value = false;
    };

    if (editingTax.value) {
        form.put(`/portal/taxes/${editingTax.value.id}`, {
            preserveScroll: true,
            onSuccess,
        });
        return;
    }

    form.post('/portal/taxes', {
        preserveScroll: true,
        onSuccess,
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
