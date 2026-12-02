<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    products: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: '',
    },
    inputId: {
        type: String,
        default: 'product_id',
    },
    required: {
        type: Boolean,
        default: false,
    },
    showStock: {
        type: Boolean,
        default: false,
    },
    disableOutOfStock: {
        type: Boolean,
        default: false,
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

const selectedProduct = computed(
    () => props.products.find((p) => p.id === props.modelValue) || null
);

const getStock = (product) => Number(product.total_stock ?? product.current_stock ?? 0);

const isItemDisabled = (product) => props.disableOutOfStock && getStock(product) <= 0;

const filteredProducts = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.products;

    return props.products.filter((p) => {
        const name = (p.name || '').toLowerCase();
        const sku = (p.sku || '').toLowerCase();
        const desc = (p.package_description || '').toLowerCase();
        return name.includes(q) || sku.includes(q) || desc.includes(q);
    });
});

watch(filteredProducts, () => {
    highlightedIndex.value = 0;
});

const openDropdown = async () => {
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

const selectProduct = (product) => {
    if (isItemDisabled(product)) return;
    emit('update:modelValue', product.id);
    closeDropdown();
};

const onKeydown = (e) => {
    if (!isOpen.value) return;

    if (e.key === 'Escape') {
        e.preventDefault();
        closeDropdown();
    } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (filteredProducts.value.length > 0) {
            highlightedIndex.value = (highlightedIndex.value + 1) % filteredProducts.value.length;
        }
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (filteredProducts.value.length > 0) {
            highlightedIndex.value =
                (highlightedIndex.value - 1 + filteredProducts.value.length) %
                filteredProducts.value.length;
        }
    } else if (e.key === 'Enter') {
        e.preventDefault();
        const item = filteredProducts.value[highlightedIndex.value];
        if (item) {
            selectProduct(item);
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

<template>
    <div ref="rootRef" class="relative">
        <!-- Hidden input so native HTML5 required validation still works -->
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
            @click="toggleDropdown"
            :aria-expanded="isOpen"
            aria-haspopup="listbox"
            class="mt-1.5 w-full flex items-center justify-between gap-2 rounded-xl border bg-white px-3.5 py-2.5 text-start text-xs sm:text-sm transition focus:outline-none focus:ring-1"
            :class="[
                error
                    ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500'
                    : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-500',
            ]"
        >
            <span v-if="selectedProduct" class="truncate text-stone-900 font-medium">
                {{ selectedProduct.name }}
                <span v-if="selectedProduct.sku" class="text-stone-500 font-mono text-xs">({{ selectedProduct.sku }})</span>
                <span v-if="selectedProduct.base_unit" class="text-stone-500"> — {{ selectedProduct.base_unit }}</span>
                <span v-if="showStock" class="text-emerald-700 font-mono text-xs">
                    [{{ getStock(selectedProduct) }} {{ selectedProduct.base_unit }}]
                </span>
            </span>
            <span v-else class="truncate text-stone-400">
                {{ placeholder || $t('Search or select medication...') }}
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

        <!-- Dropdown Panel -->
        <div
            v-if="isOpen"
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
                        :placeholder="$t('Search by name or SKU...')"
                        class="w-full rounded-lg border border-stone-200 bg-white ps-9 pe-3 py-1.5 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                    />
                </div>
            </div>

            <ul role="listbox" class="max-h-60 overflow-y-auto divide-y divide-stone-100 py-1">
                <li v-if="filteredProducts.length === 0" class="px-3.5 py-4 text-center text-xs text-stone-400">
                    {{ $t('No matching products found.') }}
                </li>

                <li
                    v-for="(product, idx) in filteredProducts"
                    :key="product.id"
                    role="option"
                    :aria-selected="product.id === modelValue"
                    @click="selectProduct(product)"
                    @mouseenter="highlightedIndex = idx"
                    class="px-3.5 py-2.5 text-xs sm:text-sm flex items-center justify-between gap-2 transition"
                    :class="[
                        isItemDisabled(product)
                            ? 'opacity-50 cursor-not-allowed bg-stone-50 text-stone-400'
                            : 'cursor-pointer',
                        !isItemDisabled(product) && idx === highlightedIndex ? 'bg-emerald-50 text-emerald-950' : '',
                        product.id === modelValue ? 'font-bold bg-emerald-50/60' : '',
                    ]"
                >
                    <div class="min-w-0">
                        <div class="truncate text-stone-900">
                            {{ product.name }}
                            <span v-if="product.sku" class="text-[11px] font-mono text-stone-500">({{ product.sku }})</span>
                        </div>
                        <div v-if="product.package_description" class="text-[11px] text-stone-500 truncate">
                            {{ product.package_description }}
                        </div>
                    </div>

                    <div class="shrink-0 flex items-center gap-1.5">
                        <span
                            v-if="showStock"
                            class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold"
                            :class="getStock(product) > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                        >
                            {{ getStock(product) }} {{ product.base_unit }}
                        </span>
                        <span v-else-if="product.base_unit" class="px-2 py-0.5 rounded-md bg-stone-100 text-stone-600 text-[11px] font-mono">
                            {{ product.base_unit }}
                        </span>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
