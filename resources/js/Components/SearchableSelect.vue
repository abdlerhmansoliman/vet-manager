<template>
    <div ref="rootRef" class="relative">
        <input
            type="text"
            :value="modelValue"
            :required="required"
            tabindex="-1"
            aria-hidden="true"
            class="sr-only pointer-events-none"
        />

        <button
            :id="inputId"
            type="button"
            :disabled="disabled"
            @click="toggleDropdown"
            :aria-expanded="isOpen"
            aria-haspopup="listbox"
            class="w-full flex items-center justify-between gap-2 rounded-xl border bg-white px-3 py-2 text-start text-xs text-stone-900 transition focus:outline-none focus:ring-1 disabled:bg-stone-50 disabled:text-stone-500 disabled:cursor-not-allowed"
            :class="[
                error
                    ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500'
                    : 'border-stone-200 focus:border-emerald-500 focus:ring-emerald-500',
            ]"
        >
            <span v-if="selectedOption" class="truncate font-medium">
                {{ selectedOption.label }}
                <span v-if="selectedOption.sublabel" class="text-stone-400 font-mono text-[11px] ms-1">
                    ({{ selectedOption.sublabel }})
                </span>
            </span>
            <span v-else class="truncate text-stone-400">
                {{ placeholder || $t('Select an option...') }}
            </span>

            <svg
                class="w-4 h-4 shrink-0 text-stone-400 transition-transform duration-150"
                :class="{ 'rotate-180': isOpen }"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
            >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <div
            v-if="isOpen && !disabled"
            @keydown="onKeydown"
            class="absolute z-50 mt-1.5 w-full rounded-xl border border-stone-200 bg-white shadow-lg overflow-hidden"
        >
            <div class="p-2 border-b border-stone-100 bg-stone-50/70">
                <div class="relative flex items-center">
                    <svg class="w-3.5 h-3.5 text-stone-400 absolute start-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="text"
                        :placeholder="searchPlaceholder || $t('Search...')"
                        class="w-full rounded-lg border border-stone-200 bg-white ps-8 pe-3 py-1.5 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>
            </div>

            <ul role="listbox" class="max-h-56 overflow-y-auto divide-y divide-stone-100 py-1">
                <li v-if="filteredOptions.length === 0" class="px-3.5 py-3 text-center text-xs text-stone-400">
                    {{ emptyText || $t('No matching options found.') }}
                </li>

                <li
                    v-for="(option, idx) in filteredOptions"
                    :key="option.value"
                    role="option"
                    :aria-selected="option.value === modelValue"
                    @click="selectOption(option)"
                    @mouseenter="highlightedIndex = idx"
                    class="px-3.5 py-2 text-xs flex items-center justify-between gap-2 transition"
                    :class="[
                        option.disabled
                            ? 'opacity-50 cursor-not-allowed bg-stone-50 text-stone-400'
                            : 'cursor-pointer',
                        !option.disabled && idx === highlightedIndex ? 'bg-emerald-50 text-emerald-950' : '',
                        option.value === modelValue ? 'font-bold bg-emerald-50/60 text-emerald-900' : 'text-stone-800',
                    ]"
                >
                    <span class="truncate">{{ option.label }}</span>
                    <span v-if="option.sublabel" class="text-[11px] font-mono text-stone-400 shrink-0">{{ option.sublabel }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: {
        type: [String, Number, null],
        default: '',
    },
    options: {
        type: Array,
        default: () => [],
    },
    valueKey: {
        type: String,
        default: 'value',
    },
    labelKey: {
        type: String,
        default: 'label',
    },
    sublabelKey: {
        type: String,
        default: 'sublabel',
    },
    inputId: {
        type: String,
        default: null,
    },
    placeholder: {
        type: String,
        default: '',
    },
    searchPlaceholder: {
        type: String,
        default: '',
    },
    emptyText: {
        type: String,
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    required: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

const rootRef = ref(null);
const searchInputRef = ref(null);
const isOpen = ref(false);
const searchQuery = ref('');
const highlightedIndex = ref(0);

const normalizedOptions = computed(() =>
    props.options.map((item) => {
        if (item !== null && typeof item === 'object') {
            return {
                value: item[props.valueKey],
                label: String(item[props.labelKey] ?? item[props.valueKey] ?? ''),
                sublabel: item[props.sublabelKey] ? String(item[props.sublabelKey]) : '',
                disabled: Boolean(item.disabled),
            };
        }
        return {
            value: item,
            label: String(item),
            sublabel: '',
            disabled: false,
        };
    })
);

const selectedOption = computed(() =>
    normalizedOptions.value.find((opt) => opt.value === props.modelValue) || null
);

const filteredOptions = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) {
        return normalizedOptions.value;
    }
    return normalizedOptions.value.filter(
        (opt) =>
            opt.label.toLowerCase().includes(q) ||
            String(opt.value).toLowerCase().includes(q) ||
            opt.sublabel.toLowerCase().includes(q)
    );
});

watch(searchQuery, () => {
    highlightedIndex.value = 0;
});

const openDropdown = async () => {
    if (props.disabled) {
        return;
    }
    isOpen.value = true;
    searchQuery.value = '';
    highlightedIndex.value = 0;
    await nextTick();
    searchInputRef.value?.focus();
};

const closeDropdown = () => {
    isOpen.value = false;
};

const toggleDropdown = () => {
    if (isOpen.value) {
        closeDropdown();
    } else {
        openDropdown();
    }
};

const selectOption = (option) => {
    if (option.disabled) {
        return;
    }
    emit('update:modelValue', option.value);
    emit('change', option);
    closeDropdown();
};

const onKeydown = (e) => {
    const list = filteredOptions.value;
    if (e.key === 'Escape') {
        e.preventDefault();
        closeDropdown();
        return;
    }
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (list.length > 0) {
            highlightedIndex.value = (highlightedIndex.value + 1) % list.length;
        }
        return;
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (list.length > 0) {
            highlightedIndex.value = (highlightedIndex.value - 1 + list.length) % list.length;
        }
        return;
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        const option = list[highlightedIndex.value];
        if (option) {
            selectOption(option);
        }
    }
};

const handleClickOutside = (e) => {
    if (rootRef.value && !rootRef.value.contains(e.target)) {
        closeDropdown();
    }
};

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
});
</script>
