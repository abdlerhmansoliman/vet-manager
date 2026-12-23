import { ref } from 'vue';

// Module-scoped shared state so Inertia navigations preserve the live WebSocket & inbox state
const notifications = ref([]);
const unreadCount = ref(0);
const isLoading = ref(false);
const hasLoaded = ref(false);
const activeToast = ref(null);
const isSocketConnected = ref(false);

let socket = null;
let reconnectTimer = null;
let toastTimer = null;
let reconnectAttempts = 0;
let connectionEpoch = 0;
let activeChannelKey = '';
let currentConfig = null;

function getXsrfToken() {
    if (typeof document === 'undefined') return '';
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function buildReverbWsUrl(reverbConfig) {
    if (!reverbConfig?.key) return null;
    const isHttps = typeof window !== 'undefined' && window.location.protocol === 'https:';
    const scheme = reverbConfig.scheme === 'https' || reverbConfig.scheme === 'wss'
        ? 'wss'
        : reverbConfig.scheme === 'http' || reverbConfig.scheme === 'ws'
        ? 'ws'
        : isHttps
        ? 'wss'
        : 'ws';
    const host = reverbConfig.host || (typeof window !== 'undefined' ? window.location.hostname : 'localhost');
    const port = Number(reverbConfig.port || (scheme === 'wss' ? 443 : 8080));
    const portSuffix = (scheme === 'wss' && port === 443) || (scheme === 'ws' && port === 80) ? '' : `:${port}`;

    return `${scheme}://${host}${portSuffix}/app/${encodeURIComponent(reverbConfig.key)}?protocol=7&client=js&version=1.0.0&flash=false`;
}

function decodePusherData(raw) {
    if (!raw) return null;
    if (typeof raw === 'object') return raw;
    if (typeof raw === 'string') {
        try {
            return JSON.parse(raw);
        } catch {
            return null;
        }
    }
    return null;
}

function disconnectSocket() {
    connectionEpoch += 1;
    activeChannelKey = '';
    currentConfig = null;
    isSocketConnected.value = false;

    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
    }

    if (socket) {
        try {
            socket.onopen = null;
            socket.onmessage = null;
            socket.onerror = null;
            socket.onclose = null;
            socket.close();
        } catch {
            // ignore
        }
        socket = null;
    }
}

function scheduleReconnect(epoch) {
    if (epoch !== connectionEpoch || !currentConfig) return;
    isSocketConnected.value = false;

    if (socket) {
        try {
            socket.close();
        } catch {
            // ignore
        }
        socket = null;
    }

    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
    }

    const delays = [2000, 4000, 8000, 16000, 30000];
    const delay = delays[Math.min(reconnectAttempts, delays.length - 1)];
    reconnectAttempts += 1;

    reconnectTimer = setTimeout(() => {
        if (epoch === connectionEpoch && currentConfig) {
            openSocket(epoch);
        }
    }, delay);
}

async function authorizeAndSubscribe(socketId, epoch) {
    if (epoch !== connectionEpoch || !currentConfig) return;
    const { tenantId, userId } = currentConfig;
    const channelName = `private-tenant.${tenantId}.user.${userId}`;

    try {
        const res = await fetch('/portal/broadcasting/auth', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify({
                socket_id: socketId,
                channel_name: channelName,
            }),
        });

        if (!res.ok || epoch !== connectionEpoch) {
            scheduleReconnect(epoch);
            return;
        }

        const data = await res.json();
        if (!data?.auth || epoch !== connectionEpoch || !socket || socket.readyState !== WebSocket.OPEN) {
            return;
        }

        socket.send(
            JSON.stringify({
                event: 'pusher:subscribe',
                data: {
                    channel: channelName,
                    auth: data.auth,
                },
            })
        );
    } catch {
        scheduleReconnect(epoch);
    }
}

function handleRealtimePayload(payload) {
    if (!payload || !payload.id) return;

    const existingIndex = notifications.value.findIndex((n) => n.id === payload.id);
    if (existingIndex === -1) {
        notifications.value = [payload, ...notifications.value].slice(0, 50);
    } else {
        const updated = [...notifications.value];
        updated[existingIndex] = payload;
        notifications.value = updated;
    }

    if (typeof payload.unread_count === 'number') {
        unreadCount.value = payload.unread_count;
    } else if (existingIndex === -1) {
        unreadCount.value += 1;
    }

    activeToast.value = payload;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        activeToast.value = null;
    }, 6500);
}

function openSocket(epoch) {
    if (epoch !== connectionEpoch || !currentConfig || typeof WebSocket === 'undefined') return;
    const wsUrl = buildReverbWsUrl(currentConfig.reverb);
    if (!wsUrl) return;

    try {
        const ws = new WebSocket(wsUrl);
        socket = ws;

        ws.onmessage = (event) => {
            if (epoch !== connectionEpoch) return;
            const frame = decodePusherData(event.data);
            if (!frame) return;

            const eventName = frame.event || '';

            if (eventName === 'pusher:ping') {
                if (ws.readyState === WebSocket.OPEN) {
                    ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
                }
                return;
            }

            if (eventName === 'pusher:connection_established') {
                const payload = decodePusherData(frame.data);
                if (payload?.socket_id) {
                    authorizeAndSubscribe(payload.socket_id, epoch);
                }
                return;
            }

            if (eventName === 'pusher_internal:subscription_succeeded') {
                reconnectAttempts = 0;
                isSocketConnected.value = true;
                return;
            }

            if (eventName === 'TenantNotificationCreated' || eventName === '.TenantNotificationCreated') {
                const payload = decodePusherData(frame.data);
                if (payload) {
                    handleRealtimePayload(payload);
                }
            }
        };

        ws.onerror = () => scheduleReconnect(epoch);
        ws.onclose = () => scheduleReconnect(epoch);
    } catch {
        scheduleReconnect(epoch);
    }
}

export function localizedNotificationTitle(item, locale = 'en') {
    const translated = item?.meta?.translations?.[locale]?.title;
    if (typeof translated === 'string' && translated.trim() !== '') {
        return translated;
    }
    return item?.title || '';
}

export function localizedNotificationBody(item, locale = 'en') {
    const translated = item?.meta?.translations?.[locale]?.body;
    if (typeof translated === 'string' && translated.trim() !== '') {
        return translated;
    }
    return item?.body || '';
}

export function resolveNotificationUrl(item) {
    const entityType = item?.entity_type || '';
    const entityId = item?.entity_id || '';

    if (entityType === 'clinical_plan') {
        return '/portal/clinical-plan';
    }
    if (entityType === 'case' && entityId) {
        return `/portal/cases/${entityId}`;
    }
    if (entityType === 'patient' && entityId) {
        return `/portal/patients/${entityId}`;
    }
    if (entityType === 'inventory_product' || entityType === 'inventory_batch') {
        return '/portal/inventory';
    }
    return '/portal/notifications';
}

export function useNotifications() {
    const syncInitialCount = (count) => {
        if (typeof count === 'number' && !hasLoaded.value) {
            unreadCount.value = count;
        }
    };

    const connect = ({ tenantId, userId, reverb }) => {
        if (!tenantId || !userId) {
            disconnectSocket();
            return;
        }

        const channelKey = `${tenantId}:${userId}:${reverb?.key || ''}`;
        if (activeChannelKey === channelKey && socket && socket.readyState <= WebSocket.OPEN) {
            return;
        }

        disconnectSocket();
        activeChannelKey = channelKey;
        currentConfig = { tenantId, userId, reverb };
        reconnectAttempts = 0;
        const epoch = ++connectionEpoch;

        if (reverb?.key) {
            openSocket(epoch);
        }
    };

    const fetchNotifications = async (unreadOnly = false) => {
        isLoading.value = true;
        try {
            const url = unreadOnly
                ? '/portal/notifications?unread_only=1&per_page=15'
                : '/portal/notifications?per_page=15';
            const res = await fetch(url, {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!res.ok) return;
            const json = await res.json();
            notifications.value = Array.isArray(json.data) ? json.data : [];
            if (typeof json.unread_count === 'number') {
                unreadCount.value = json.unread_count;
            }
            hasLoaded.value = true;
        } catch {
            // Keep existing cached list on transient network error
        } finally {
            isLoading.value = false;
        }
    };

    const markAsRead = async (id) => {
        const target = notifications.value.find((n) => n.id === id);
        if (target && !target.read_at) {
            target.read_at = new Date().toISOString();
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }

        try {
            const res = await fetch(`/portal/notifications/${encodeURIComponent(id)}/read`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
            });
            if (res.ok) {
                const json = await res.json();
                if (typeof json.unread_count === 'number') {
                    unreadCount.value = json.unread_count;
                }
            }
        } catch {
            // optimistic state stays intact
        }
    };

    const markAllAsRead = async () => {
        const now = new Date().toISOString();
        notifications.value = notifications.value.map((n) => (n.read_at ? n : { ...n, read_at: now }));
        unreadCount.value = 0;

        try {
            await fetch('/portal/notifications/read-all', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
            });
        } catch {
            // ignore transient failure
        }
    };

    const dismissToast = () => {
        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }
        activeToast.value = null;
    };

    return {
        notifications,
        unreadCount,
        isLoading,
        hasLoaded,
        activeToast,
        isSocketConnected,
        syncInitialCount,
        connect,
        disconnect: disconnectSocket,
        fetchNotifications,
        markAsRead,
        markAllAsRead,
        dismissToast,
    };
}
