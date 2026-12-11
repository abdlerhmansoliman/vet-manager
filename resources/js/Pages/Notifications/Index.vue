<template>
    <ClinicLayout :title="$t('Notifications')">
        <Head :title="$t('Notifications')" />

        <div class="space-y-5">
            <!-- Header Card -->
            <div class="bg-white rounded-2xl border border-stone-200 p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5">
                        <h1 class="text-lg font-extrabold text-stone-900">{{ $t('Notifications') }}</h1>
                        <span
                            v-if="unreadCount > 0"
                            class="text-xs font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700"
                        >
                            {{ unreadCount }} {{ $t('Unread') }}
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1">
                        {{ $t('Case assignments, stock alerts, and sync updates will appear here.') }}
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1">
                        <Link
                            href="/portal/notifications"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="[filter === 'all' ? 'bg-white text-stone-900 shadow-2xs' : 'text-stone-500 hover:text-stone-800']"
                        >
                            {{ $t('All') }}
                        </Link>
                        <Link
                            href="/portal/notifications?filter=unread"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="[filter === 'unread' ? 'bg-white text-stone-900 shadow-2xs' : 'text-stone-500 hover:text-stone-800']"
                        >
                            {{ $t('Unread') }}
                        </Link>
                    </div>

                    <button
                        v-if="unreadCount > 0"
                        type="button"
                        @click="markAll"
                        class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition"
                    >
                        {{ $t('Mark all read') }}
                    </button>
                </div>
            </div>

            <!-- Notifications List -->
            <div class="bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                <div v-if="notifications.length === 0" class="px-6 py-14 text-center">
                    <div class="w-12 h-12 rounded-2xl bg-stone-100 text-stone-400 mx-auto flex items-center justify-center mb-3">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                    </div>
                    <h2 class="text-sm font-bold text-stone-800">{{ $t('No notifications yet') }}</h2>
                    <p class="text-xs text-stone-500 mt-1">
                        {{ $t('Case assignments, stock alerts, and sync updates will appear here.') }}
                    </p>
                </div>

                <div v-else class="divide-y divide-stone-100">
                    <div
                        v-for="item in notifications"
                        :key="item.id"
                        class="p-4 sm:p-5 flex items-start gap-4 transition hover:bg-stone-50/80"
                        :class="[!item.read_at ? 'bg-emerald-50/35' : 'bg-white']"
                    >
                        <div
                            class="w-10 h-10 rounded-xl shrink-0 flex items-center justify-center"
                            :class="iconClasses(item.type)"
                        >
                            <svg v-if="item.type === 'case_assigned' || item.type === 'patient_assigned'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                            <svg v-else-if="item.type === 'low_stock' || item.type === 'batch_expiring_soon'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-2 min-w-0">
                                    <h3 class="text-sm text-stone-900 truncate" :class="[!item.read_at ? 'font-extrabold' : 'font-semibold']">
                                        {{ localizedNotificationTitle(item, currentLocale) }}
                                    </h3>
                                    <span v-if="!item.read_at" class="w-2 h-2 rounded-full bg-rose-500 shrink-0" />
                                </div>
                                <span class="text-[11px] text-stone-400 font-mono shrink-0">
                                    {{ formatTimestamp(item.created_at) }}
                                </span>
                            </div>

                            <p class="text-xs text-stone-600 mt-1">
                                {{ localizedNotificationBody(item, currentLocale) }}
                            </p>

                            <!-- Structured Metadata Pills -->
                            <div v-if="metaBadges(item).length > 0" class="flex flex-wrap gap-2 mt-2.5">
                                <span
                                    v-for="badge in metaBadges(item)"
                                    :key="badge.label"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-stone-100 text-stone-700 text-[11px] font-mono"
                                >
                                    <span class="font-sans text-stone-500">{{ badge.label }}:</span>
                                    <span class="font-bold">{{ badge.value }}</span>
                                </span>
                            </div>

                            <div class="flex items-center gap-3 mt-3">
                                <button
                                    v-if="hasDirectTarget(item)"
                                    type="button"
                                    @click="openTarget(item)"
                                    class="text-xs font-bold text-emerald-700 hover:text-emerald-800 transition"
                                >
                                    {{ $t('View') }}
                                </button>
                                <button
                                    v-if="!item.read_at"
                                    type="button"
                                    @click="markSingleRead(item)"
                                    class="text-xs font-semibold text-stone-500 hover:text-stone-800 transition"
                                >
                                    {{ $t('Mark as read') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pagination Footer -->
                <div
                    v-if="pagination.last_page > 1"
                    class="px-5 py-3 border-t border-stone-100 bg-stone-50/70 flex items-center justify-between text-xs"
                >
                    <span class="text-stone-500">
                        {{ $t('Page') }} {{ pagination.current_page }} / {{ pagination.last_page }}
                    </span>
                    <div class="flex items-center gap-2">
                        <Link
                            v-if="pagination.prev_page_url"
                            :href="pagination.prev_page_url"
                            class="px-3 py-1.5 rounded-lg border border-stone-200 bg-white text-stone-700 font-semibold hover:bg-stone-100 transition"
                        >
                            {{ $t('Previous') }}
                        </Link>
                        <Link
                            v-if="pagination.next_page_url"
                            :href="pagination.next_page_url"
                            class="px-3 py-1.5 rounded-lg border border-stone-200 bg-white text-stone-700 font-semibold hover:bg-stone-100 transition"
                        >
                            {{ $t('Next') }}
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import {
    useNotifications,
    localizedNotificationTitle,
    localizedNotificationBody,
    resolveNotificationUrl,
} from '@/composables/useNotifications';

const props = defineProps({
    notifications: {
        type: Array,
        default: () => [],
    },
    unreadCount: {
        type: Number,
        default: 0,
    },
    filter: {
        type: String,
        default: 'all',
    },
    pagination: {
        type: Object,
        default: () => ({ current_page: 1, last_page: 1, total: 0 }),
    },
});

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'en');
const { markAsRead, markAllAsRead } = useNotifications();

const hasDirectTarget = (item) =>
    ['case', 'patient', 'inventory_product', 'inventory_batch'].includes(item.entity_type);

const openTarget = async (item) => {
    if (!item.read_at) {
        await markAsRead(item.id);
    }
    router.visit(resolveNotificationUrl(item));
};

const markSingleRead = async (item) => {
    await markAsRead(item.id);
    router.reload({ only: ['notifications', 'unreadCount', 'unreadNotificationsCount'] });
};

const markAll = async () => {
    await markAllAsRead();
    router.reload({ only: ['notifications', 'unreadCount', 'unreadNotificationsCount'] });
};

const iconClasses = (type) => {
    if (type === 'case_assigned' || type === 'patient_assigned') {
        return 'bg-emerald-100 text-emerald-700';
    }
    if (type === 'low_stock' || type === 'batch_expiring_soon') {
        return 'bg-amber-100 text-amber-700';
    }
    return 'bg-rose-100 text-rose-700';
};

const metaBadges = (item) => {
    const meta = item.meta || {};
    const badges = [];
    const unit = meta.base_unit ? ` ${meta.base_unit}` : '';

    if (meta.remaining_stock !== undefined && meta.remaining_stock !== null) {
        badges.push({ label: trans('Remaining Stock'), value: `${meta.remaining_stock}${unit}` });
    }
    if (meta.threshold !== undefined && meta.threshold !== null) {
        badges.push({ label: trans('Alert Threshold'), value: `${meta.threshold}${unit}` });
    }
    if (meta.batch_number) {
        badges.push({ label: trans('Batch Number'), value: meta.batch_number });
    }
    if (meta.expiration_date) {
        badges.push({ label: trans('Expiration Date'), value: meta.expiration_date });
    }
    if (meta.reason) {
        badges.push({ label: trans('Reason'), value: meta.reason });
    }
    return badges;
};

const formatTimestamp = (iso) => {
    if (!iso) return '';
    try {
        return new Intl.DateTimeFormat(currentLocale.value === 'ar' ? 'ar-EG' : 'en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
};
</script>
