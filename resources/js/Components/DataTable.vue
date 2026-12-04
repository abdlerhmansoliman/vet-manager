<template>
    <div class="bg-white rounded-2xl border border-stone-200/80 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse" :class="compact ? 'text-xs' : 'text-xs sm:text-sm'">
                <thead>
                    <tr class="bg-stone-50/90 border-b border-stone-200 text-[11px] font-bold text-stone-500 uppercase tracking-wider">
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            :class="[
                                compact ? 'py-2.5 px-4' : 'py-3.5 px-5',
                                alignClass(col.align),
                                col.headerClass || '',
                            ]"
                        >
                            <button
                                v-if="col.sortable"
                                type="button"
                                @click="toggleSort(col.key)"
                                class="inline-flex items-center gap-1 font-bold uppercase tracking-wider hover:text-stone-900 transition cursor-pointer"
                            >
                                <span>{{ col.label }}</span>
                                <span v-if="sortBy === col.key" class="text-emerald-600 text-[10px]">
                                    {{ sortDir === 'asc' ? '▲' : '▼' }}
                                </span>
                                <span v-else class="text-stone-300 text-[10px]">⇅</span>
                            </button>
                            <span v-else>{{ col.label }}</span>
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-100">
                    <template v-for="(row, idx) in rows" :key="row[rowKey] ?? idx">
                        <tr
                            @click="clickableRow ? emit('row-click', row) : null"
                            class="hover:bg-stone-50/80 transition-colors"
                            :class="{ 'cursor-pointer': clickableRow }"
                        >
                            <td
                                v-for="col in columns"
                                :key="col.key"
                                :class="[
                                    compact ? 'py-2.5 px-4' : 'py-3.5 px-5',
                                    alignClass(col.align),
                                    col.cellClass || '',
                                ]"
                            >
                                <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]" :index="idx">
                                    {{ row[col.key] ?? '—' }}
                                </slot>
                            </td>
                        </tr>

                        <slot name="expanded" :row="row" :index="idx" :colspan="columns.length" />
                    </template>

                    <tr v-if="!rows || rows.length === 0">
                        <td :colspan="columns.length" class="py-10 px-5 text-center text-stone-400 text-xs">
                            <slot name="empty">
                                {{ emptyText || $t('No records found.') }}
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="pagination && pagination.last_page > 1"
            class="px-5 py-3 border-t border-stone-100 bg-stone-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-stone-600"
        >
            <span>
                {{ $t('Total:') }} <strong class="text-stone-900">{{ pagination.total }}</strong>
            </span>
            <div class="flex items-center gap-1 flex-wrap">
                <template v-for="(link, idx) in pagination.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="px-2.5 py-1 rounded-lg border text-xs font-semibold transition"
                        :class="link.active ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-stone-700 border-stone-200 hover:bg-stone-100'"
                        v-html="link.label"
                    />
                    <span v-else class="px-2.5 py-1 text-stone-400" v-html="link.label" />
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    columns: {
        type: Array,
        required: true,
    },
    rows: {
        type: Array,
        default: () => [],
    },
    rowKey: {
        type: String,
        default: 'id',
    },
    sortBy: {
        type: String,
        default: '',
    },
    sortDir: {
        type: String,
        default: 'desc',
    },
    pagination: {
        type: Object,
        default: null,
    },
    emptyText: {
        type: String,
        default: '',
    },
    clickableRow: {
        type: Boolean,
        default: false,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['sort', 'row-click']);

const alignClass = (align) => {
    if (align === 'end' || align === 'right') {
        return 'text-end';
    }
    if (align === 'center') {
        return 'text-center';
    }
    return 'text-start';
};

const toggleSort = (key) => {
    const nextDir = props.sortBy === key && props.sortDir === 'asc' ? 'desc' : 'asc';
    emit('sort', { key, dir: nextDir });
};
</script>
