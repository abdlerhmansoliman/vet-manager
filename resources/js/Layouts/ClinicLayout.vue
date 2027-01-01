<template>
    <div class="min-h-screen w-full bg-[#F3F4F6] flex flex-col antialiased">
        <!-- FULL-WIDTH TOP NAVBAR -->
        <header class="w-full bg-white/95 backdrop-blur-md border-b border-stone-200/80 sticky top-0 z-40 h-16 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
            <!-- Start: Mobile Menu Toggle, Brand Logo & Active Clinic Selector -->
            <div class="flex items-center gap-3 min-w-0">
                <button
                    type="button"
                    @click="isMobileSidebarOpen = !isMobileSidebarOpen"
                    class="md:hidden p-2 rounded-lg text-stone-600 hover:bg-stone-100 focus:outline-none"
                >
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>

                <!-- Brand Logo -->
                <Link href="/portal/dashboard" class="flex items-center gap-2.5 min-w-0 group shrink-0">
                    <img
                        v-if="currentTenant?.logo_url"
                        :src="currentTenant.logo_url"
                        :alt="currentTenant.name"
                        class="w-9 h-9 rounded-full object-cover border border-stone-200 shrink-0 shadow-2xs"
                    />
                    <div
                        v-else
                        class="w-9 h-9 rounded-full bg-gradient-to-r from-[#0869E2] to-[#1EA8F3] flex items-center justify-center text-white shadow-[0_6px_16px_-4px_rgba(8,105,226,0.45)] shrink-0 group-hover:scale-105 transition"
                    >
                        <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                    </div>
                    <div class="hidden sm:block min-w-0">
                        <span class="font-extrabold text-sm tracking-tight text-stone-900 truncate block leading-tight">
                            {{ currentTenant?.name || 'VetManager' }}
                        </span>
                        <span class="text-[11px] font-semibold text-[#0869E2] truncate block">
                            VetManager • {{ $t('Clinic Portal') }}
                        </span>
                    </div>
                </Link>

                <!-- Active Clinic Selector Dropdown -->
                <div class="relative ms-1" v-if="currentTenant">
                    <button
                        type="button"
                        @click="isClinicMenuOpen = !isClinicMenuOpen"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-stone-200 bg-stone-50 hover:bg-stone-100 text-sm font-semibold text-stone-800 transition"
                    >
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                        <span class="font-bold truncate max-w-[140px]">{{ currentTenant.name }}</span>
                        <span class="text-[11px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 uppercase font-bold">{{ currentTenant.plan || 'Standard' }}</span>
                        <svg class="w-3.5 h-3.5 text-stone-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div
                        v-if="isClinicMenuOpen"
                        class="absolute start-0 mt-1.5 w-64 rounded-xl bg-white shadow-xl border border-stone-200 py-1.5 z-50 animate-fade-in"
                    >
                        <div class="px-3 py-1.5 text-xs font-bold text-stone-400 uppercase tracking-wider">
                            {{ $t('Switch Clinic Tenant') }}
                        </div>
                        <button
                            v-for="clinic in userClinics"
                            :key="clinic.id"
                            type="button"
                            @click="switchClinic(clinic.id)"
                            class="w-full text-start px-3 py-2 text-sm flex items-center justify-between hover:bg-emerald-50/80 transition"
                            :class="[clinic.id === currentTenant.id ? 'font-bold text-emerald-800 bg-emerald-50/50' : 'text-stone-700']"
                        >
                            <span class="truncate">{{ clinic.name }}</span>
                            <span v-if="clinic.id === currentTenant.id" class="text-emerald-600 text-xs font-bold">✓</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- End: Notifications, Language Toggle & User Profile -->
            <div class="flex items-center gap-2 sm:gap-3">
                <NotificationBell v-if="auth && currentTenant" />

                <!-- Language Switcher -->
                <button
                    v-if="currentLocale === 'en'"
                    @click="switchLocale('ar')"
                    type="button"
                    class="px-3 py-1.5 text-sm font-bold rounded-xl border border-stone-200 text-stone-700 hover:bg-stone-100 transition"
                >
                    العربية
                </button>
                <button
                    v-else
                    @click="switchLocale('en')"
                    type="button"
                    class="px-3 py-1.5 text-sm font-bold rounded-xl border border-stone-200 text-stone-700 hover:bg-stone-100 transition"
                >
                    English
                </button>

                <!-- User Menu -->
                <div class="relative" v-if="auth">
                    <button
                        type="button"
                        @click="isUserMenuOpen = !isUserMenuOpen"
                        class="flex items-center gap-2 p-1.5 rounded-xl hover:bg-stone-100 transition text-start"
                    >
                        <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 font-bold flex items-center justify-center text-sm">
                            {{ auth.name ? auth.name.charAt(0).toUpperCase() : 'U' }}
                        </div>
                        <div class="hidden md:block leading-tight">
                            <span class="block text-sm font-bold text-stone-900 truncate max-w-[140px]">{{ auth.name }}</span>
                            <span class="block text-xs text-stone-500 capitalize">{{ auth.role || 'Staff' }}</span>
                        </div>
                        <svg class="w-3.5 h-3.5 text-stone-400 hidden md:block" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div
                        v-if="isUserMenuOpen"
                        class="absolute end-0 mt-1.5 w-52 rounded-xl bg-white shadow-xl border border-stone-200 py-1.5 z-50 animate-fade-in"
                    >
                        <div class="px-3 py-2 border-b border-stone-100">
                            <span class="block text-sm font-bold text-stone-900">{{ auth.name }}</span>
                            <span class="block text-xs text-stone-500 truncate">{{ auth.email }}</span>
                        </div>

                        <button
                            type="button"
                            @click="logout"
                            class="w-full text-start px-3 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 flex items-center gap-2 transition"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                            <span>{{ $t('Sign Out') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- BODY ROW: FLOATING SIDEBAR (BELOW NAVBAR) + CONTENT -->
        <div class="flex-1 flex min-w-0">
            <!-- FLOATING COLLAPSIBLE GLASSMORPHIC SIDEBAR (Desktop) -->
            <div
                class="hidden md:block shrink-0 sticky top-16 h-[calc(100vh-4rem)] z-30 relative transition-[width] duration-300 ease-in-out"
                :class="isSidebarCollapsed ? 'w-[88px]' : 'w-[296px]'"
            >
                <aside
                    @mouseenter="isSidebarHovered = isSidebarCollapsed"
                    @mouseleave="isSidebarHovered = false"
                    class="absolute top-6 bottom-4 start-4 flex flex-col backdrop-blur-xl transition-all duration-300 ease-in-out overflow-hidden"
                    :class="
                        isVisuallyCollapsed
                            ? 'w-[72px] rounded-[36px] bg-gradient-to-b from-[#0869E2] to-[#1EA8F3] border border-white/20 shadow-[0_18px_45px_-12px_rgba(8,105,226,0.5)]'
                            : 'w-[280px] rounded-3xl bg-white/85 border border-stone-200/80 shadow-[0_18px_45px_-12px_rgba(15,23,42,0.12)]'
                    "
                >
                    <!-- Collapse / Expand Bar -->
                    <div
                        class="h-13 px-3 border-b flex items-center shrink-0 transition-all duration-300"
                        :class="isVisuallyCollapsed ? 'justify-center border-white/20' : 'justify-between gap-2 border-stone-200/70'"
                    >
                        <span
                            v-if="!isVisuallyCollapsed"
                            class="text-xs font-extrabold uppercase tracking-wider text-stone-400 px-1 truncate"
                        >
                            {{ $t('Clinic Portal') }}
                        </span>

                        <button
                            type="button"
                            @click="toggleSidebar"
                            :title="isSidebarCollapsed ? $t('Expand') : $t('Collapse')"
                            class="w-9 h-9 rounded-full flex items-center justify-center shrink-0 transition"
                            :class="
                                isVisuallyCollapsed
                                    ? 'bg-white/15 hover:bg-white/25 text-white'
                                    : 'bg-stone-100 hover:bg-stone-200/80 text-stone-600 hover:text-stone-900'
                            "
                        >
                            <svg
                                class="w-4 h-4 transition-transform duration-300 rtl:rotate-180"
                                :class="isSidebarCollapsed ? 'rotate-180 rtl:rotate-0' : ''"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>
                    </div>

                    <!-- Sidebar Navigation Links -->
                    <nav
                        class="sidebar-scroll flex-1 overflow-y-auto py-3 space-y-1.5"
                        :class="isVisuallyCollapsed ? 'px-2' : 'px-3'"
                    >
                        <Link
                            v-for="item in navigationItems"
                            :key="item.name"
                            :href="item.href"
                            :title="isVisuallyCollapsed ? item.name : undefined"
                            class="group flex items-center rounded-full text-xs font-semibold transition-all duration-300 ease-in-out"
                            :class="[
                                isVisuallyCollapsed ? 'justify-center p-1' : 'gap-3 px-2 py-1.5',
                                !isVisuallyCollapsed && isNavActive(item)
                                    ? 'bg-gradient-to-r from-[#0869E2] to-[#1EA8F3] text-white font-bold shadow-[0_8px_20px_-4px_rgba(8,105,226,0.45)]'
                                    : !isVisuallyCollapsed
                                        ? 'text-stone-700 hover:bg-stone-100/90 hover:text-stone-900'
                                        : '',
                            ]"
                        >
                            <span
                                class="w-9 h-9 rounded-full flex items-center justify-center shrink-0 transition-all duration-300"
                                :class="[
                                    isNavActive(item)
                                        ? isVisuallyCollapsed
                                            ? 'bg-white text-[#0869E2] shadow-[0_0_18px_rgba(255,255,255,0.55)]'
                                            : 'bg-white/20 text-white'
                                        : isVisuallyCollapsed
                                            ? 'bg-white/15 text-white group-hover:bg-white/25'
                                            : 'bg-stone-100 text-stone-600 group-hover:bg-white group-hover:text-[#0869E2] group-hover:shadow-2xs',
                                ]"
                            >
                                <svg class="w-4.5 h-4.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                            </span>
                            <span
                                class="whitespace-nowrap overflow-hidden transition-all duration-300 ease-in-out"
                                :class="isVisuallyCollapsed ? 'opacity-0 max-w-0' : 'opacity-100 max-w-[190px]'"
                            >
                                {{ item.name }}
                            </span>
                        </Link>
                    </nav>
                </aside>
            </div>

            <!-- MOBILE SIDEBAR OVERLAY -->
            <div v-if="isMobileSidebarOpen" class="fixed inset-x-0 top-16 bottom-0 z-50 md:hidden bg-stone-900/35 backdrop-blur-xs flex p-3">
                <div class="w-72 max-w-full bg-white/95 backdrop-blur-xl border border-stone-200/80 rounded-3xl h-full p-4 space-y-3 shadow-2xl flex flex-col">
                    <div class="flex items-center justify-between pb-3 border-b border-stone-200/70">
                        <Link href="/portal/dashboard" @click="isMobileSidebarOpen = false" class="flex items-center gap-2.5 min-w-0">
                            <img
                                v-if="currentTenant?.logo_url"
                                :src="currentTenant.logo_url"
                                :alt="currentTenant.name"
                                class="w-9 h-9 rounded-full object-cover border border-stone-200 shrink-0"
                            />
                            <div v-else class="w-9 h-9 rounded-full bg-gradient-to-r from-[#0869E2] to-[#1EA8F3] flex items-center justify-center text-white shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                            </div>
                            <span class="font-extrabold text-stone-900 text-base truncate">{{ currentTenant?.name || 'VetManager' }}</span>
                        </Link>
                        <button @click="isMobileSidebarOpen = false" class="text-stone-400 hover:text-stone-700 p-1">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <nav class="sidebar-scroll space-y-1.5 flex-1 overflow-y-auto">
                        <Link
                            v-for="item in navigationItems"
                            :key="item.name"
                            :href="item.href"
                            @click="isMobileSidebarOpen = false"
                            class="flex items-center gap-3 px-2.5 py-1.5 rounded-full text-sm font-semibold transition"
                            :class="[
                                isNavActive(item)
                                    ? 'bg-gradient-to-r from-[#0869E2] to-[#1EA8F3] text-white font-bold shadow-[0_8px_20px_-4px_rgba(8,105,226,0.45)]'
                                    : 'text-stone-700 hover:bg-stone-100 hover:text-stone-900',
                            ]"
                        >
                            <span
                                class="w-8 h-8 rounded-full flex items-center justify-center shrink-0"
                                :class="isNavActive(item) ? 'bg-white/20 text-white' : 'bg-stone-100 text-stone-600'"
                            >
                                <svg class="w-4.5 h-4.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                            </span>
                            <span class="truncate">{{ item.name }}</span>
                        </Link>
                    </nav>
                </div>
                <div class="flex-1" @click="isMobileSidebarOpen = false" />
            </div>

            <!-- PRIMARY CONTENT AREA -->
            <main class="flex-1 min-w-0 px-4 sm:px-6 py-6">
                <slot />
            </main>
        </div>

        <FlashToast />
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import FlashToast from '@/Components/FlashToast.vue';
import NotificationBell from '@/Components/NotificationBell.vue';
import { trans, loadLanguageAsync } from 'laravel-vue-i18n';
import sidebarItems from '@/config/sidebar.json';

defineProps({
    title: {
        type: String,
        default: 'Clinic Portal',
    },
    fullWidth: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const auth = computed(() => page.props.auth?.user);
const currentTenant = computed(() => page.props.currentTenant);
const userClinics = computed(() => page.props.userClinics || []);
const currentLocale = computed(() => page.props.locale || 'en');

const isClinicMenuOpen = ref(false);
const isUserMenuOpen = ref(false);
const isMobileSidebarOpen = ref(false);
const isSidebarCollapsed = ref(
    typeof window !== 'undefined' && window.localStorage.getItem('vetmanager_sidebar_collapsed') === '1'
);
const isSidebarHovered = ref(false);
const isVisuallyCollapsed = computed(() => isSidebarCollapsed.value && !isSidebarHovered.value);

const toggleSidebar = () => {
    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    isSidebarHovered.value = false;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem('vetmanager_sidebar_collapsed', isSidebarCollapsed.value ? '1' : '0');
    }
};

const navigationItems = computed(() => {
    void currentLocale.value;
    return sidebarItems.map((item) => ({
        ...item,
        name: trans(item.labelKey),
    }));
});

const isNavActive = (item) => {
    const url = page.url || '';
    if (!url.startsWith(item.href)) {
        return false;
    }
    if (Array.isArray(item.excludePrefixes)) {
        return !item.excludePrefixes.some((prefix) => url.startsWith(prefix));
    }
    return true;
};

const switchClinic = (tenantId) => {
    isClinicMenuOpen.value = false;
    router.post('/portal/switch-clinic', { tenant_id: tenantId });
};

const switchLocale = async (lang) => {
    try {
        await loadLanguageAsync(lang);
    } catch (err) {
        console.error('Failed to load language chunk:', err);
    }
    router.post('/locale', { locale: lang }, { preserveScroll: true });
};

const logout = () => {
    router.post('/portal/logout');
};
</script>
