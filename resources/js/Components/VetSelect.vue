<template>
    <div ref="rootRef" class="relative">
        <button
            :id="inputId"
            type="button"
            :disabled="disabled"
            @click="toggleDropdown"
            :aria-expanded="isOpen"
            aria-haspopup="listbox"
            class="mt-1.5 w-full flex items-center justify-between gap-2 rounded-xl border bg-white px-3.5 py-2.5 text-start text-xs sm:text-sm transition focus:outline-none focus:ring-1"
            :class="[
                disabled ? 'bg-stone-50 text-stone-500 cursor-not-allowed border-stone-200' : '',
                error
                    ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500'
                    : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-500',
            ]"
        >
            <span v-if="selectedVet" class="truncate text-stone-900 font-medium">
                {{ selectedVet.name }}
                <span v-if="selectedVet.role" class="text-stone-500 text-xs">({{ formatRole(selectedVet.role) }})</span>
            </span>
            <span v-else class="truncate text-stone-400">
                {{ placeholder || $t('Assign attending doctor...') }}
            </span>

            <svg
                v-if="!disabled"
                class="w-4 h-4 shrink-0 text-stone-400 transition-transform duration-150"
                :class="{ 'rotate-180': isOpen }"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
            >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <!-- Dropdown Panel -->
        <div
            v-if="isOpen && !disabled"
            @keydown="onKeydown"
            class="absolute z-50 mt-1.5 w-full rounded-xl border border-stone-200 bg-white shadow-lg overflow-hidden"
        >
            <div class="p-2 border-b border-stone-100 bg-stone-50/70">
                <div class="relative flex items-center">
                    <svg class="w-4 h-4 text-stone-400 absolute start-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="text"
                        :placeholder="$t('Search doctor by name or role...')"
                        class="w-full rounded-lg border border-stone-200 bg-white ps-9 pe-3 py-1.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>
            </div>

            <ul role="listbox" class="max-h-60 overflow-y-auto divide-y divide-stone-100 py-1">
                <li
                    v-if="allowEmpty"
                    role="option"
                    :aria-selected="!modelValue"
                    @click="clearSelection"
                    class="px-3.5 py-2 text-xs text-stone-500 cursor-pointer hover:bg-stone-50 transition"
                >
                    {{ $t('Auto-assign to me') }}
                </li>

                <li v-if="filteredVets.length === 0" class="px-3.5 py-4 text-center text-xs text-stone-400">
                    {{ $t('No matching doctors found.') }}
                </li>

                <li
                    v-for="(vet, idx) in filteredVets"
                    :key="vet.id"
                    role="option"
                    :aria-selected="vet.id === modelValue"
                    @click="selectVet(vet)"
                    @mouseenter="highlightedIndex = idx"
                    class="px-3.5 py-2.5 text-xs sm:text-sm flex items-center justify-between gap-2 cursor-pointer transition"
                    :class="[
                        idx === highlightedIndex ? 'bg-emerald-50 text-emerald-950' : '',
                        vet.id === modelValue ? 'font-bold bg-emerald-50/60' : '',
                    ]"
                >
                    <span class="truncate text-stone-900">{{ vet.name }}</span>
                    <span class="shrink-0 px-2 py-0.5 rounded-md bg-stone-100 text-stone-600 text-[11px] font-medium">
                        {{ formatRole(vet.role) }}
                    </span>
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    vets: {
        type: Array,
        default: () => [],
    },
    inputId: {
        type: String,
        default: 'primary_veterinarian_id',
    },
    placeholder: {
        type: String,
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    allowEmpty: {
        type: Boolean,
        default: true,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue']);

const rootRef = ref(null);
const searchInputRef = ref(null);
const isOpen = ref(false);
const searchQuery = ref('');
const highlightedIndex = ref(0);

const selectedVet = computed(() =>
    props.vets.find((v) => v.id === props.modelValue) || null
);

const formatRole = (role) => {
    if (!role) return '';
    return String(role).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
};

const filteredVets = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.vets;
    return props.vets.filter((v) => {
        const name = (v.name || '').toLowerCase();
        const role = (v.role || '').toLowerCase();
        return name.includes(q) || role.includes(q);
    });
});

watch(filteredVets, () => {
    highlightedIndex.value = 0;
});

const openDropdown = async () => {
    if (props.disabled) return;
    isOpen.value = true;
    searchQuery.value = '';
    highlightedIndex.value = 0;
    await nextTick();
    searchInputRef.value?.focus();
};

const closeDropdown = () => {
    isOpen.value = false;
    searchQuery.value = '';
};

const toggleDropdown = () => {
    if (isOpen.value) {
        closeDropdown();
    } else {
        openDropdown();
    }
};

const selectVet = (vet) => {
    emit('update:modelValue', vet.id);
    closeDropdown();
};

const clearSelection = () => {
    emit('update:modelValue', '');
    closeDropdown();
};

const onKeydown = (e) => {
    if (e.key === 'Escape') {
        e.preventDefault();
        closeDropdown();
    } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (filteredVets.value.length > 0) {
            highlightedIndex.value = (highlightedIndex.value + 1) % filteredVets.value.length;
        }
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (filteredVets.value.length > 0) {
            highlightedIndex.value = (highlightedIndex.value - 1 + filteredVets.value.length) % filteredVets.value.length;
        }
    } else if (e.key === 'Enter') {
        e.preventDefault();
        const vet = filteredVets.value[highlightedIndex.value];
        if (vet) selectVet(vet);
    }
};

const onClickOutside = (e) => {
    if (rootRef.value && !rootRef.value.contains(e.target)) {
        closeDropdown();
    }
};

onMounted(() => document.addEventListener('click', onClickOutside));
onBeforeUnmount(() => document.removeEventListener('click', onClickOutside));
</script>
