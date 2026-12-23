<template>
    <div ref="containerRef" class="relative">
        <!-- Bell Trigger Button -->
        <button
            type="button"
            @click="toggleDropdown"
            :aria-label="$t('Notifications')"
            class="relative p-2 rounded-xl border border-stone-200/80 bg-stone-50/70 hover:bg-stone-100 text-stone-700 transition focus:outline-none focus:ring-2 focus:ring-emerald-500/30"
        >
            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"
                />
            </svg>
            <span
                v-if="unreadCount > 0"
                class="absolute -top-1 -end-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold flex items-center justify-center shadow-xs ring-2 ring-white"
            >
                {{ unreadCount > 99 ? '99+' : unreadCount }}
            </span>
        </button>

        <!-- Dropdown Popover -->
        <div
            v-if="isOpen"
            class="absolute end-0 mt-2 w-80 sm:w-96 rounded-2xl bg-white shadow-xl border border-stone-200 overflow-hidden z-50"
        >
            <div class="px-4 py-3 border-b border-stone-100 flex items-center justify-between gap-2 bg-stone-50/70">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-extrabold text-stone-900">{{ $t('Notifications') }}</span>
                    <span
                        v-if="unreadCount > 0"
                        class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-rose-100 text-rose-700"
                    >
                        {{ unreadCount }}
                    </span>
                </div>
                <button
                    v-if="unreadCount > 0"
                    type="button"
                    @click="handleMarkAllRead"
                    class="text-[11px] font-bold text-emerald-700 hover:text-emerald-800 transition"
                >
                    {{ $t('Mark all read') }}
                </button>
            </div>

            <div class="max-h-96 overflow-y-auto divide-y divide-stone-100">
                <div v-if="isLoading && notifications.length === 0" class="px-4 py-8 text-center text-xs text-stone-400">
                    {{ $t('Loading notifications...') }}
                </div>

                <div v-else-if="notifications.length === 0" class="px-4 py-8 text-center">
                    <p class="text-xs font-bold text-stone-700">{{ $t('No notifications yet') }}</p>
                    <p class="text-[11px] text-stone-400 mt-1">
                        {{ $t('Case assignments, stock alerts, and sync updates will appear here.') }}
                    </p>
                </div>

                <button
                    v-for="item in notifications"
                    :key="item.id"
                    type="button"
                    @click="openNotification(item)"
                    class="w-full text-start px-4 py-3 hover:bg-stone-50 transition flex items-start gap-3"
                    :class="[!item.read_at ? 'bg-emerald-50/40' : 'bg-white']"
                >
                    <div
                        class="w-8 h-8 rounded-xl shrink-0 flex items-center justify-center mt-0.5"
                        :class="iconClasses(item.type)"
                    >
                        <svg v-if="item.type === 'case_assigned' || item.type === 'patient_assigned'" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        <svg v-else-if="item.type === 'low_stock' || item.type === 'batch_expiring_soon'" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                        <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>

                    <div class="flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-xs text-stone-900 truncate" :class="[!item.read_at ? 'font-extrabold' : 'font-semibold']">
                                {{ localizedNotificationTitle(item, currentLocale) }}
                            </p>
                            <span v-if="!item.read_at" class="w-2 h-2 rounded-full bg-rose-500 shrink-0 mt-1" />
                        </div>
                        <p class="text-[11px] text-stone-500 mt-0.5 line-clamp-2">
                            {{ localizedNotificationBody(item, currentLocale) }}
                        </p>
                        <p class="text-[10px] text-stone-400 mt-1 font-mono">
                            {{ formatTimestamp(item.created_at) }}
                        </p>
                    </div>
                </button>
            </div>

            <div class="px-4 py-2.5 border-t border-stone-100 bg-stone-50/70 text-center">
                <Link
                    href="/portal/notifications"
                    @click="isOpen = false"
                    class="text-xs font-bold text-emerald-700 hover:text-emerald-800 transition"
                >
                    {{ $t('View all notifications') }}
                </Link>
            </div>
        </div>

        <!-- Real-Time Floating Toast Banner -->
        <div
            v-if="activeToast"
            class="fixed top-20 end-6 z-50 w-80 sm:w-96 rounded-2xl bg-white shadow-2xl border border-emerald-200 p-4 flex items-start gap-3"
        >
            <div class="w-9 h-9 rounded-xl shrink-0 flex items-center justify-center" :class="iconClasses(activeToast.type)">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-xs font-extrabold text-stone-900 truncate">
                    {{ localizedNotificationTitle(activeToast, currentLocale) }}
                </p>
                <p class="text-[11px] text-stone-600 mt-0.5 line-clamp-2">
                    {{ localizedNotificationBody(activeToast, currentLocale) }}
                </p>
                <div class="mt-2 flex items-center gap-3">
                    <button
                        type="button"
                        @click="openToastTarget(activeToast)"
                        class="text-[11px] font-extrabold text-emerald-700 hover:text-emerald-800 transition"
                    >
                        {{ $t('View') }}
                    </button>
                    <button
                        type="button"
                        @click="dismissToast"
                        class="text-[11px] font-semibold text-stone-400 hover:text-stone-600 transition"
                    >
                        {{ $t('Dismiss') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    useNotifications,
    localizedNotificationTitle,
    localizedNotificationBody,
    resolveNotificationUrl,
} from '@/composables/useNotifications';

const page = usePage();
const containerRef = ref(null);
const isOpen = ref(false);

const auth = computed(() => page.props.auth?.user);
const currentTenant = computed(() => page.props.currentTenant);
const currentLocale = computed(() => page.props.locale || 'en');
const reverbConfig = computed(() => page.props.reverb || {});

const {
    notifications,
    unreadCount,
    isLoading,
    activeToast,
    syncInitialCount,
    connect,
    disconnect,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    dismissToast,
} = useNotifications();

watch(
    () => page.props.unreadNotificationsCount,
    (count) => syncInitialCount(count),
    { immediate: true }
);

watch(
    [() => currentTenant.value?.id, () => auth.value?.id, () => reverbConfig.value?.key],
    ([tenantId, userId]) => {
        if (tenantId && userId) {
            connect({
                tenantId,
                userId,
                reverb: reverbConfig.value,
            });
        } else {
            disconnect();
        }
    },
    { immediate: true }
);

const toggleDropdown = async () => {
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        await fetchNotifications();
    }
};

const handleMarkAllRead = async () => {
    await markAllAsRead();
};

const openNotification = async (item) => {
    isOpen.value = false;
    if (!item.read_at) {
        await markAsRead(item.id);
    }
    router.visit(resolveNotificationUrl(item));
};

const openToastTarget = async (item) => {
    dismissToast();
    if (!item.read_at) {
        await markAsRead(item.id);
    }
    router.visit(resolveNotificationUrl(item));
};

const iconClasses = (type) => {
    if (type === 'case_assigned' || type === 'patient_assigned') {
        return 'bg-emerald-100 text-emerald-700';
    }
    if (type === 'medication_dose_due' || type === 'medication_shift_digest' || type === 'care_plan_daily_digest') {
        return 'bg-teal-100 text-teal-700';
    }
    if (type === 'low_stock' || type === 'batch_expiring_soon') {
        return 'bg-amber-100 text-amber-700';
    }
    return 'bg-rose-100 text-rose-700';
};

const formatTimestamp = (iso) => {
    if (!iso) return '';
    try {
        return new Intl.DateTimeFormat(currentLocale.value === 'ar' ? 'ar-EG' : 'en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
};

const handleClickOutside = (event) => {
    if (isOpen.value && containerRef.value && !containerRef.value.contains(event.target)) {
        isOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
});
</script>
