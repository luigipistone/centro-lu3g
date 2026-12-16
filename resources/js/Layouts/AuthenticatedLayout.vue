<script setup>
import Wrapped2026 from '@/Components/Wrapped2026.vue';
import { Gift } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import SeasonalArtwork from '@/Components/SeasonalArtwork.vue';
import PlayfulCompletionEffect from '@/Components/PlayfulCompletionEffect.vue';
import { isSeasonalTheme } from '@/utils/seasonalArt';
import { browserNotificationSupport, enableCentroBrowserNotifications, ensureCentroPushSubscription, showCentroBrowserNotification } from '@/utils/browserNotifications';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    ExternalLink,
    Bookmark,
    Briefcase,
    Calendar,
    CalendarX,
    CheckSquare,
    ChevronDown,
    FileText,
    KeyRound,
    Menu,
    LayoutDashboard,
    LogOut,
    Mail,
    Megaphone,
    Search,
    Settings,
    Moon,
    PackageOpen,
    Boxes,
    Wrench,
    WandSparkles,
    Sun,
    Target,
    UserCog,
    Users,
    X,
} from '@lucide/vue';

const showingNavigationDropdown = ref(false);
const notificationMenuOpen = ref(false);
const collapsedGroups = ref({
    Aggiornamenti: true,
    Amministrazione: true,
});
const darkMode = ref(false);
const completionEffect = ref(null);
const completionEffectKey = ref(0);
const SIDEBAR_MIN_WIDTH = 84;
const SIDEBAR_MAX_WIDTH = 360;
const SIDEBAR_COLLAPSE_AT = 132;
const page = usePage();
const sidebarWidth = ref(256);
const sidebarStorageKey = computed(() => `centro:sidebar-width:${page.props.auth?.user?.id || 'guest'}`);
const sidebarResizing = ref(false);
const sidebarCollapsed = computed(() => sidebarWidth.value < SIDEBAR_COLLAPSE_AT);
const notificationPermission = ref('unsupported');
const notificationStatusMessage = ref('');
const notificationPermissionBusy = ref(false);
let notificationPoller = null;
let completionEffectTimer = null;
let sidebarResizeStartX = 0;
let sidebarResizeStartWidth = 256;

function resizeSidebar(event) {
    if (!sidebarResizing.value) return;
    sidebarWidth.value = Math.min(SIDEBAR_MAX_WIDTH, Math.max(
        SIDEBAR_MIN_WIDTH,
        sidebarResizeStartWidth + event.clientX - sidebarResizeStartX,
    ));
}

function stopSidebarResize() {
    if (!sidebarResizing.value) return;
    sidebarResizing.value = false;
    document.body.classList.remove('sidebar-is-resizing');
    window.localStorage.setItem(sidebarStorageKey.value, String(Math.round(sidebarWidth.value)));
    window.removeEventListener('pointermove', resizeSidebar);
    window.removeEventListener('pointerup', stopSidebarResize);
    window.removeEventListener('pointercancel', stopSidebarResize);
}

function startSidebarResize(event) {
    sidebarResizeStartX = event.clientX;
    sidebarResizeStartWidth = sidebarWidth.value;
    sidebarResizing.value = true;
    document.body.classList.add('sidebar-is-resizing');
    window.addEventListener('pointermove', resizeSidebar);
    window.addEventListener('pointerup', stopSidebarResize);
    window.addEventListener('pointercancel', stopSidebarResize);
}

const latestNotifications = computed(() => page.props.notifications?.latest || []);
const latestUnreadNotification = computed(() => latestNotifications.value.find((notification) => !notification.read));
const notificationBadgeCount = computed(() => page.props.notifications?.unread || 0);
const notificationStorageKey = computed(() => `centro:last-browser-notification:${page.props.auth?.user?.id || 'guest'}`);
const themeStorageKey = 'centro:theme';
const seasonalThemeActive = computed(() => isSeasonalTheme(page.props.eventTheme));
watch(() => page.props.eventTheme, (theme) => {
    document.documentElement.dataset.eventTheme = theme || 'standard';
    initializeTheme();
});
const currentRole = computed(() => page.props.auth?.user?.role || 'guest');
const wrapped = ref(null);
const wrappedExpired = ref(false);
const wrappedOffer = computed(() => wrappedExpired.value ? null : page.props.wrapped2026);

watch(() => page.props.wrapped2026?.expiresAt, (expiresAt, _, cleanup) => {
    if (!expiresAt) return;
    let timer;
    function checkExpiry() {
        clearTimeout(timer);
        const remaining = expiresAt * 1000 - Date.now();
        wrappedExpired.value = remaining <= 0;
        if (remaining > 0) timer = setTimeout(checkExpiry, Math.min(remaining, 2147483647));
    }
    checkExpiry();
    window.addEventListener('pageshow', checkExpiry);
    document.addEventListener('visibilitychange', checkExpiry);
    cleanup(() => {
        clearTimeout(timer);
        window.removeEventListener('pageshow', checkExpiry);
        document.removeEventListener('visibilitychange', checkExpiry);
    });
}, { immediate: true });
const isSuperadmin = computed(() => currentRole.value === 'superadmin');
const permissions = computed(() => page.props.auth?.user?.permissions || []);

function can(permission) {
    return isSuperadmin.value || permissions.value.includes(permission);
}

function navigationActive(name) {
    if (['ai-agency.index', 'modules.index'].includes(name)) {
        return route().current('ai-agency.*') || route().current('modules.*');
    }
    return route().current(name) || (name === 'tools.index' && route().current('tools.*'));
}

function isGroupOpen(group) {
    return !group.collapsible || !collapsedGroups.value[group.label];
}

function toggleGroup(group) {
    if (!group.collapsible) return;

    collapsedGroups.value = {
        ...collapsedGroups.value,
        [group.label]: !collapsedGroups.value[group.label],
    };
}

function pseudoRandomPercent(index, salt = 1, min = 0, max = 100) {
    const raw = Math.sin((index + 1) * (salt * 12.9898)) * 43758.5453;
    const unit = raw - Math.floor(raw);
    return min + unit * (max - min);
}

function completionParticleStyle(index, kind) {
    if (kind === 'firework') {
        return {
            '--i': index,
            '--x': `${pseudoRandomPercent(index, 3.7, 8, 92)}%`,
            '--y': `${pseudoRandomPercent(index, 8.9, 10, 82)}%`,
            '--delay': `${pseudoRandomPercent(index, 2.3, 0, 1900)}ms`,
            '--scale': pseudoRandomPercent(index, 4.1, 0.72, 1.28),
        };
    }

    if (kind === 'snow') {
        return {
            '--i': index,
            '--x': `${pseudoRandomPercent(index, 5.1, 0, 100)}%`,
            '--delay': `${pseudoRandomPercent(index, 1.9, 0, 2200)}ms`,
            '--duration': `${pseudoRandomPercent(index, 7.3, 4.2, 7.2)}s`,
            '--size': `${pseudoRandomPercent(index, 9.1, 3, 9)}px`,
            '--drift': `${pseudoRandomPercent(index, 6.4, -90, 90)}px`,
            '--start-y': `${pseudoRandomPercent(index, 2.8, -70, -8)}vh`,
        };
    }

    return { '--i': index };
}

function applyTheme(enabled, persist = true) {
    darkMode.value = enabled;
    document.documentElement.classList.toggle('dark', enabled);
    if (persist) window.localStorage.setItem(themeStorageKey, enabled ? 'dark' : 'light');
}

function initializeTheme() {
    // Event palettes own their appearance; retain the user's standard-theme preference.
    if (seasonalThemeActive.value) {
        applyTheme(false, false);
        return;
    }
    const savedTheme = window.localStorage.getItem(themeStorageKey);
    const prefersDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches;
    applyTheme(savedTheme ? savedTheme === 'dark' : prefersDark, false);
}

function toggleDarkMode() {
    if (seasonalThemeActive.value) return;
    applyTheme(!darkMode.value);
}

function requestFloatingUiClose() {
    window.dispatchEvent(new CustomEvent('centro:close-floating-ui'));
}

function toggleNotificationMenu() {
    const nextOpen = !notificationMenuOpen.value;
    if (nextOpen) requestFloatingUiClose();
    notificationMenuOpen.value = nextOpen;
}

function closeLayoutFloatingUi() {
    notificationMenuOpen.value = false;
}

function playCompletionEffect(event = null) {
    if (isSeasonalTheme(page.props.eventTheme)) {
        completionEffect.value = null;
        window.dispatchEvent(new Event('centro:season-celebrate'));
        return;
    }
    const effect = event?.detail?.effect || page.props.auth?.user?.completion_effect || 'balloons';
    completionEffect.value = effect;
    completionEffectKey.value += 1;
    window.clearTimeout(completionEffectTimer);
    completionEffectTimer = window.setTimeout(() => {
        completionEffect.value = null;
    }, 5600);
}

function refreshNotificationPermission() {
    notificationPermission.value = browserNotificationSupport();
}

function handleBrowserPermissionEvent(event) {
    notificationPermission.value = event.detail?.permission || browserNotificationSupport();
    notificationStatusMessage.value = notificationPermission.value === 'granted'
        ? 'Notifiche browser attivate.'
        : 'Il browser non ha concesso il permesso notifiche.';
}

function rememberLatestNotification() {
    const latest = latestNotifications.value[0];
    if (latest?.id) {
        window.localStorage.setItem(notificationStorageKey.value, latest.id);
    }
}

function handlePushMessage(event) {
    if (event.data?.type !== 'centro:push-received') return;
    if (event.data.id) window.localStorage.setItem(notificationStorageKey.value, event.data.id);
    router.reload({ only: ['notifications'], preserveScroll: true, preserveState: true });
}

async function enableBrowserNotifications() {
    if (notificationPermissionBusy.value) return;

    notificationPermissionBusy.value = true;
    notificationStatusMessage.value = '';
    try {
        const result = await enableCentroBrowserNotifications(page.props.push?.vapidPublicKey);
        notificationPermission.value = result.permission;
        notificationStatusMessage.value = result.message;
    } catch (error) {
        console.warn('Attivazione notifiche non riuscita', error);
        notificationPermission.value = browserNotificationSupport();
        notificationStatusMessage.value = 'Attivazione non riuscita. Controlla i permessi notifiche del browser per questo sito.';
    } finally {
        notificationPermissionBusy.value = false;
    }
    rememberLatestNotification();
}

async function maybeShowBrowserNotification(notification) {
    if (typeof window === 'undefined' || !notification || notificationPermission.value !== 'granted') return;

    const lastId = window.localStorage.getItem(notificationStorageKey.value);
    if (lastId === notification.id) return;

    window.localStorage.setItem(notificationStorageKey.value, notification.id);
    await showCentroBrowserNotification('Il Centro', {
        body: notification.message,
        tag: notification.id,
        renotify: false,
        data: { url: notificationHref(notification) },
    });
}

function notificationHref(notification) {
    return notification.url || route('notifications.index');
}

function openNotification(notification) {
    notificationMenuOpen.value = false;

    if (notification.read) {
        router.visit(notificationHref(notification));
        return;
    }

    router.patch(route('notifications.read', notification.id), {}, {
        preserveScroll: true,
        onFinish: () => router.visit(notificationHref(notification)),
    });
}

function markAllNotificationsReadFromMenu() {
    router.patch(route('notifications.read-all'), {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            router.reload({ only: ['notifications'], preserveScroll: true, preserveState: true });
        },
    });
}

watch(latestUnreadNotification, (notification) => {
    maybeShowBrowserNotification(notification);
});

onMounted(() => {
    document.documentElement.dataset.eventTheme = page.props.eventTheme || 'standard';
    const storedSidebarWidth = window.localStorage.getItem(sidebarStorageKey.value);
    const savedSidebarWidth = Number(storedSidebarWidth);
    if (storedSidebarWidth !== null && storedSidebarWidth !== '' && Number.isFinite(savedSidebarWidth)) {
        sidebarWidth.value = Math.min(SIDEBAR_MAX_WIDTH, Math.max(SIDEBAR_MIN_WIDTH, savedSidebarWidth));
    }
    initializeTheme();
    refreshNotificationPermission();
    ensureCentroPushSubscription(page.props.push?.vapidPublicKey);
    rememberLatestNotification();
    window.addEventListener('centro:task-completed', playCompletionEffect);
    window.addEventListener('centro:browser-notification-permission', handleBrowserPermissionEvent);
    window.addEventListener('centro:close-floating-ui', closeLayoutFloatingUi);
    navigator.serviceWorker?.addEventListener('message', handlePushMessage);
    notificationPoller = window.setInterval(() => {
        router.reload({ only: ['notifications'], preserveScroll: true, preserveState: true });
    }, 15000);
});

onUnmounted(() => {
    stopSidebarResize();
    window.clearInterval(notificationPoller);
    window.clearTimeout(completionEffectTimer);
    window.removeEventListener('centro:task-completed', playCompletionEffect);
    window.removeEventListener('centro:browser-notification-permission', handleBrowserPermissionEvent);
    window.removeEventListener('centro:close-floating-ui', closeLayoutFloatingUi);
    navigator.serviceWorker?.removeEventListener('message', handlePushMessage);
});

const groups = computed(() => {
    const sectionForRoute = (name) => ({
        'clients.index': 'clients', 'projects.index': 'projects', 'tasks.index': 'tasks',
        'requests.index': 'requests',
        'calendar.index': 'calendar', 'documents.index': 'documents', 'passwords.index': 'passwords', 'favorites.index': 'favorites', 'tools.index': 'tools',
        'absences.index': 'absences', 'users.index': 'users',
        'modules.index': 'modules', 'inventory.index': 'inventory', 'ai-agency.index': 'ai_agency',
        'updates.social': 'social', 'updates.newsletter': 'newsletter',
        'updates.seo': 'seo', 'updates.adv': 'adv',
    })[name];
    const visible = (name) => ['superadmin', 'admin'].includes(page.props.auth?.user?.role)
        || page.props.sectionVisibility?.[sectionForRoute(name)] !== false;
    const permitted = (routeName, label, icon, permission = null) => (
        visible(routeName) && (!permission || can(permission)) ? [routeName, label, icon] : null
    );
    const compact = (links) => links.filter(Boolean);

    return [
        {
            label: 'Menu',
            links: compact([
                permitted('dashboard', 'Dashboard', LayoutDashboard, 'dashboard.view'),
                permitted('clients.index', 'Clienti', Users, 'clients.view'),
                permitted('projects.index', 'Progetti', Briefcase, 'projects.view'),
                permitted('tasks.index', 'Task', CheckSquare, 'tasks.view'),
                permitted('requests.index', 'Richieste clienti', Mail, 'requests.manage'),
                permitted('calendar.index', 'Calendario', Calendar, 'calendar.view'),
                permitted('documents.index', 'Documenti', FileText, 'documents.view'),
                permitted('passwords.index', 'Password', KeyRound, 'passwords.view'),
                permitted('favorites.index', 'Preferiti', Bookmark, 'favorites.view'),
                permitted('tools.index', 'Strumenti', Wrench, 'tools.view'),
                permitted('absences.index', 'Assenze', CalendarX, 'absences.manage'),
                permitted('monitoring.ai.manage', 'Centro AI', WandSparkles),
            ]),
        },
        {
            label: 'Aggiornamenti',
            collapsible: true,
            links: can('updates.view') ? compact([
                permitted('updates.social', 'Social', Megaphone),
                permitted('updates.newsletter', 'Newsletter', Mail),
                permitted('updates.seo', 'SEO', Search),
                permitted('updates.adv', 'ADV', Target),
            ]) : [],
        },
        {
            label: 'Amministrazione',
            collapsible: true,
            links: compact([
                permitted('notifications.index', 'Notifiche', Bell),
                permitted('users.index', 'Utenti', UserCog, 'users.view'),
                permitted('ai-agency.index', 'Agenzia AI', WandSparkles, 'ai_agency.view')
                    || permitted('modules.index', 'Agenzia AI', WandSparkles, 'modules.view'),
                permitted('inventory.index', 'Inventario', Boxes, 'inventory.view'),
                permitted('settings.index', 'Impostazioni', Settings, 'settings.manage'),
            ]),
        },
    ].filter((group) => group.links.length);
});
</script>

<template>
    <div class="app-shell min-h-screen bg-[hsl(var(--background))]">
        <Wrapped2026 v-if="wrappedOffer" :key="page.props.auth.user.id" ref="wrapped" :auto="wrappedOffer.auto" />
        <aside
            class="desktop-sidebar fixed inset-y-0 left-0 z-30 hidden flex-col border-r border-white/60 bg-white/62 shadow-[20px_0_55px_rgba(28,42,73,0.08)] backdrop-blur-2xl lg:flex"
            :class="{ 'is-collapsed': sidebarCollapsed, 'is-resizing': sidebarResizing }"
            :style="{ width: `${sidebarWidth}px` }"
        >
            <div :class="['flex min-h-16 items-center border-b border-white/60 px-3', sidebarCollapsed ? 'flex-col justify-center gap-1 py-2' : 'justify-between']">
                <Link :href="route('dashboard')" :class="['flex items-center font-semibold tracking-tight text-gray-950', sidebarCollapsed ? 'justify-center' : 'gap-2']" title="Dashboard">
                    <span class="brand-mark">
                        <ApplicationLogo class="h-7 w-7" />
                    </span>
                    <span v-if="!sidebarCollapsed">Il Centro</span>
                </Link>
                <div :class="['flex items-center', sidebarCollapsed ? 'gap-0' : 'gap-1']">
                    <button
                        v-if="!seasonalThemeActive"
                        type="button"
                        :class="['inline-flex items-center justify-center rounded-2xl text-gray-500 transition hover:bg-white/70 hover:text-[hsl(var(--primary-app))] hover:shadow-[inset_0_1px_0_rgba(255,255,255,0.72)]', sidebarCollapsed ? 'h-8 w-8' : 'h-9 w-9']"
                        :aria-label="darkMode ? 'Disattiva modalità dark' : 'Attiva modalità dark'"
                        :title="darkMode ? 'Modalità chiara' : 'Modalità dark'"
                        @click="toggleDarkMode"
                    >
                        <Sun v-if="darkMode" class="h-[18px] w-[18px]" :stroke-width="1.7" />
                        <Moon v-else class="h-[18px] w-[18px]" :stroke-width="1.7" />
                    </button>
                    <div class="relative">
                        <button
                            type="button"
                            :class="['relative inline-flex items-center justify-center rounded-2xl text-gray-500 transition hover:bg-white/70 hover:text-[hsl(var(--primary-app))] hover:shadow-[inset_0_1px_0_rgba(255,255,255,0.72)]', sidebarCollapsed ? 'h-8 w-8' : 'h-9 w-9']"
                            :aria-expanded="notificationMenuOpen"
                            aria-label="Apri notifiche"
                            @click="toggleNotificationMenu"
                        >
                            <Bell class="h-[18px] w-[18px]" :stroke-width="1.6" />
                            <span
                                v-if="notificationBadgeCount"
                                class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white"
                            >
                                {{ notificationBadgeCount > 9 ? '9+' : notificationBadgeCount }}
                            </span>
                        </button>

                        <Teleport to="body">
                        <button
                            v-if="notificationMenuOpen"
                            type="button"
                            class="fixed inset-0 z-[7800] cursor-default bg-transparent"
                            aria-label="Chiudi notifiche"
                            @click="notificationMenuOpen = false"
                        ></button>

                        <div
                            v-if="notificationMenuOpen"
                            class="app-popover fixed top-4 z-[7900] w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-white bg-white shadow-[0_24px_70px_rgba(28,42,73,0.14)]"
                            :style="{ left: `${sidebarWidth + 16}px` }"
                            @click.stop
                        >
                            <div class="flex items-center justify-between border-b border-white/60 px-3 py-2">
                                <span class="text-sm font-semibold text-gray-900">Notifiche</span>
                                <div class="flex items-center gap-3">
                                    <button
                                        v-if="notificationBadgeCount"
                                        type="button"
                                        class="text-xs font-medium text-gray-500 transition hover:text-[hsl(var(--primary-app))]"
                                        @click="markAllNotificationsReadFromMenu"
                                    >
                                        Segna come lette
                                    </button>
                                    <Link :href="route('notifications.index')" class="text-xs font-medium text-[hsl(var(--primary-app))] hover:text-[hsl(var(--primary-app-dark))]" @click="notificationMenuOpen = false">Vedi tutte</Link>
                                </div>
                            </div>
                            <div v-if="notificationPermission === 'default'" class="border-b border-white/60 px-3 py-2">
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-[hsl(var(--primary-app))] transition hover:text-[hsl(var(--primary-app-dark))] disabled:cursor-wait disabled:opacity-60"
                                    :disabled="notificationPermissionBusy"
                                    @click="enableBrowserNotifications"
                                >
                                    {{ notificationPermissionBusy ? 'Attivazione...' : 'Attiva notifiche browser' }}
                                </button>
                            </div>
                            <div v-else-if="notificationStatusMessage" class="border-b border-white/60 px-3 py-2 text-xs text-gray-500">
                                {{ notificationStatusMessage }}
                            </div>
                            <div v-if="$page.props.notifications?.latest?.length" class="max-h-80 overflow-y-auto py-1">
                                <div
                                    v-for="notification in $page.props.notifications.latest"
                                    :key="notification.id"
                                    :class="['flex items-center border-l-2 transition hover:bg-white/58', notification.read ? 'border-transparent text-gray-600' : 'border-indigo-600 bg-indigo-50/70 text-gray-900']"
                                >
                                    <button type="button" class="min-w-0 flex-1 px-3 py-2 text-left text-sm" @click="openNotification(notification)">
                                        <span class="line-clamp-2">{{ notification.message }}</span>
                                        <span class="mt-1 block text-[11px] text-gray-400">{{ notification.read ? 'Letta' : 'Da leggere' }}</span>
                                    </button>
                                    <button type="button" class="icon-btn mr-2 h-8 w-8 shrink-0" title="Apri la sezione" :aria-label="`Apri la sezione: ${notification.message}`" @click="openNotification(notification)">
                                        <ExternalLink class="h-4 w-4" :stroke-width="1.7" />
                                    </button>
                                </div>
                            </div>
                            <div v-else class="px-3 py-8 text-center text-sm text-gray-500">Nessuna notifica</div>
                        </div>
                        </Teleport>
                    </div>
                </div>
            </div>

            <div :class="['flex-1 overflow-y-auto pt-4', sidebarCollapsed ? 'px-2' : 'p-3']">
                <div v-for="group in groups" :key="group.label" class="mb-5">
                    <button
                        v-if="group.collapsible && !sidebarCollapsed"
                        type="button"
                        class="mb-2 flex w-full items-center gap-1.5 rounded-2xl px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400 transition hover:bg-white/58 hover:text-gray-600"
                        :aria-expanded="isGroupOpen(group)"
                        @click="toggleGroup(group)"
                    >
                        <component v-if="group.icon" :is="group.icon" class="h-3 w-3" :stroke-width="1.6" />
                        <span class="min-w-0 flex-1">{{ group.label }}</span>
                        <ChevronDown :class="['h-3.5 w-3.5 transition-transform', isGroupOpen(group) ? 'rotate-180' : '']" :stroke-width="1.8" />
                    </button>
                    <div v-else-if="!sidebarCollapsed" class="mb-2 flex items-center gap-1.5 px-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400">
                        <component v-if="group.icon" :is="group.icon" class="h-3 w-3" :stroke-width="1.6" />
                        {{ group.label }}
                    </div>
                    <div v-show="sidebarCollapsed || isGroupOpen(group)" class="space-y-1">
                        <component
                            :is="name === 'monitoring.ai.manage' ? 'a' : Link"
                            v-for="[name, label, icon] in group.links"
                            :key="name"
                            :href="route(name)"
                            :class="['nav-link', sidebarCollapsed ? 'justify-center px-0' : '', navigationActive(name) ? 'nav-link-active' : '']"
                            :title="sidebarCollapsed ? label : undefined"
                        >
                            <component :is="icon" class="h-[18px] w-[18px]" :stroke-width="1.6" />
                            <span v-if="!sidebarCollapsed">{{ label }}</span>
                        </component>
                    </div>
                </div>
            </div>

            <div :class="['border-t border-white/60', sidebarCollapsed ? 'p-2' : 'p-3']">
                <Link :href="route('profile.edit')" :class="['mb-2 flex items-center rounded-2xl p-2 transition hover:bg-white/58', sidebarCollapsed ? 'justify-center' : 'gap-2']" title="Profilo">
                    <UserAvatar :user="$page.props.auth.user" size="sm" />
                    <div v-if="!sidebarCollapsed" class="min-w-0">
                        <div class="truncate text-xs font-semibold text-gray-900">{{ $page.props.auth.user.name }}</div>
                        <div class="truncate text-[10px] text-gray-500">{{ $page.props.auth.user.email }}</div>
                    </div>
                </Link>
                <a href="/esci-app" :class="['nav-link w-full', sidebarCollapsed ? 'justify-center px-0' : '']" title="Esci">
                    <LogOut class="h-[18px] w-[18px]" :stroke-width="1.6" />
                    <span v-if="!sidebarCollapsed">Esci</span>
                </a>
            </div>
            <button
                type="button"
                class="sidebar-resize-handle"
                aria-label="Ridimensiona barra laterale"
                title="Trascina per ridimensionare"
                @pointerdown.prevent="startSidebarResize"
            ></button>
        </aside>

        <div class="desktop-shell min-w-0" :style="{ '--sidebar-width': `${sidebarWidth}px` }">
            <nav class="sticky top-0 z-30 border-b border-white/60 bg-white/68 shadow-[0_16px_40px_rgba(28,42,73,0.08)] backdrop-blur-2xl lg:hidden">
                <div class="px-4 sm:px-6">
                    <div class="flex h-16 justify-between">
                        <div class="flex items-center">
                            <Link :href="route('dashboard')" class="flex items-center gap-2 font-semibold text-gray-950">
                                <span class="brand-mark">
                                    <ApplicationLogo class="h-7 w-7" />
                                </span>
                                Il Centro
                            </Link>
                        </div>

                        <div class="flex items-center gap-1 sm:gap-2">
                            <button v-if="wrappedOffer" class="wrapped-launch" type="button"
                                aria-label="Wrapped 2026" title="Wrapped 2026" aria-haspopup="dialog"
                                @click="showingNavigationDropdown = false; wrapped.open()">
                                <Gift aria-hidden="true" :size="20" />
                            </button>
                            <button
                                v-if="!seasonalThemeActive"
                                type="button"
                                class="inline-flex h-10 w-10 items-center justify-center rounded-2xl text-gray-500 transition hover:bg-white/70 hover:text-[hsl(var(--primary-app))]"
                                :aria-label="darkMode ? 'Disattiva modalità dark' : 'Attiva modalità dark'"
                                :title="darkMode ? 'Modalità chiara' : 'Modalità dark'"
                                @click="toggleDarkMode"
                            >
                                <Sun v-if="darkMode" class="h-[18px] w-[18px]" :stroke-width="1.7" />
                                <Moon v-else class="h-[18px] w-[18px]" :stroke-width="1.7" />
                            </button>
                            <Link
                                :href="route('notifications.index')"
                                class="relative inline-flex h-10 w-10 items-center justify-center rounded-2xl text-gray-500 transition hover:bg-white/70 hover:text-[hsl(var(--primary-app))]"
                            >
                                <Bell class="h-[18px] w-[18px]" :stroke-width="1.6" />
                                <span
                                    v-if="notificationBadgeCount"
                                    class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white"
                                >
                                    {{ notificationBadgeCount > 9 ? '9+' : notificationBadgeCount }}
                                </span>
                            </Link>
                            <!-- Settings Dropdown -->
                            <div class="relative hidden lg:block">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <span class="inline-flex rounded-2xl">
                                            <button
                                                type="button"
                                                class="inline-flex items-center rounded-2xl border border-white/70 bg-white/64 px-3 py-2 text-sm font-semibold leading-4 text-gray-600 shadow-[inset_0_1px_0_rgba(255,255,255,0.72)] transition duration-150 ease-in-out hover:text-gray-900 focus:outline-none"
                                            >
                                                <UserAvatar :user="$page.props.auth.user" size="xs" />
                                                <span class="ml-2">{{ $page.props.auth.user.name }}</span>

                                                <ChevronDown class="-me-0.5 ms-2 h-4 w-4" :stroke-width="1.8" />
                                            </button>
                                        </span>
                                    </template>

                                    <template #content>
                                        <DropdownLink
                                            :href="route('profile.edit')"
                                        >
                                            Profilo
                                        </DropdownLink>
                                        <DropdownLink href="/esci-app">
                                            Esci
                                        </DropdownLink>
                                    </template>
                                </Dropdown>
                            </div>

                            <button
                                type="button"
                                :aria-label="showingNavigationDropdown ? 'Chiudi menu' : 'Apri menu'"
                                :aria-expanded="showingNavigationDropdown"
                                @click="
                                    showingNavigationDropdown =
                                        !showingNavigationDropdown
                                "
                                class="inline-flex h-10 w-10 items-center justify-center rounded-2xl text-gray-500 transition duration-150 ease-in-out hover:bg-white/70 hover:text-gray-900 focus:bg-white/70 focus:text-gray-900 focus:outline-none"
                            >
                                <X v-if="showingNavigationDropdown" class="h-5 w-5" :stroke-width="1.8" />
                                <Menu v-else class="h-5 w-5" :stroke-width="1.8" />
                            </button>
                        </div>
                    </div>
                </div>

                <button
                    v-if="showingNavigationDropdown"
                    type="button"
                    class="fixed inset-0 top-16 z-20 bg-transparent lg:hidden"
                    aria-label="Chiudi menu"
                    @click="showingNavigationDropdown = false"
                ></button>

                <!-- Responsive Navigation Menu -->
                <div
                    :class="{
                        block: showingNavigationDropdown,
                        hidden: !showingNavigationDropdown,
                    }"
                    class="relative z-30 max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-white/60 bg-white/95 backdrop-blur-2xl lg:hidden"
                >
                    <div class="space-y-1 pb-3 pt-2">
                        <template v-for="group in groups" :key="group.label">
                            <button
                                v-if="group.collapsible"
                                type="button"
                                class="flex w-full items-center justify-between px-4 py-2 text-left text-xs font-semibold uppercase tracking-[0.12em] text-gray-400"
                                :aria-expanded="isGroupOpen(group)"
                                @click="toggleGroup(group)"
                            >
                                <span class="inline-flex items-center gap-1.5">
                                    <component v-if="group.icon" :is="group.icon" class="h-3 w-3" :stroke-width="1.6" />
                                    {{ group.label }}
                                </span>
                                <ChevronDown :class="['h-4 w-4 transition-transform', isGroupOpen(group) ? 'rotate-180' : '']" :stroke-width="1.8" />
                            </button>
                            <div v-else class="px-4 pb-1 pt-2 text-xs font-semibold uppercase tracking-[0.12em] text-gray-400">
                                {{ group.label }}
                            </div>
                            <div v-show="isGroupOpen(group)" class="space-y-1">
                                <component
                                    :is="name === 'monitoring.ai.manage' ? 'a' : ResponsiveNavLink"
                                    :class="name === 'monitoring.ai.manage' ? 'nav-link' : undefined"
                                    v-for="[name, label] in group.links"
                                    :key="name"
                                    :href="route(name)"
                                    :active="navigationActive(name)"
                                    @click="showingNavigationDropdown = false"
                                >
                                    {{ label }}
                                </component>
                            </div>
                        </template>
                    </div>

                    <!-- Responsive Settings Options -->
                    <div
                        class="border-t border-white/60 pb-1 pt-4"
                    >
                        <div class="px-4">
                            <div
                                class="text-base font-medium text-gray-800"
                            >
                                {{ $page.props.auth.user.name }}
                            </div>
                            <div class="text-sm font-medium text-gray-500">
                                {{ $page.props.auth.user.email }}
                            </div>
                        </div>

                        <div class="mt-3 space-y-1">
                            <ResponsiveNavLink :href="route('profile.edit')" @click="showingNavigationDropdown = false">Profilo</ResponsiveNavLink>
                            <ResponsiveNavLink href="/esci-app">
                                Esci
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            <header class="relative z-[2000] overflow-visible border-b border-white/70 bg-white/72 backdrop-blur-xl" v-if="$slots.header || wrappedOffer" :class="{ 'hidden lg:block': !$slots.header }">
                <div class="relative z-[2001] min-w-0 overflow-visible px-4 py-6 sm:px-6 lg:px-8"
                    :class="{ 'lg:flex lg:items-center lg:gap-5': wrappedOffer }">
                    <template v-if="wrappedOffer">
                        <div class="min-w-0 flex-1"><slot name="header" /></div>
                        <button class="wrapped-launch hidden lg:inline-flex" type="button"
                            aria-haspopup="dialog" @click="wrapped.open()">
                            <Gift aria-hidden="true" :size="19" /> Wrapped 2026
                        </button>
                    </template>
                    <slot v-else name="header" />
                </div>
            </header>

            <!-- Page Content -->
            <main class="relative min-h-[calc(100vh-4rem)] min-w-0">
                <slot />
            </main>
        </div>

        <Teleport to="body">
            <SeasonalArtwork :key="`effect-${page.props.eventTheme}`" mode="effect" />
            <SeasonalArtwork :key="`atmosphere-${page.props.eventTheme}`" mode="atmosphere" />
            <PlayfulCompletionEffect
                v-if="['snow', 'snowfall', 'mario', 'rocket'].includes(completionEffect)"
                :key="completionEffectKey"
                :effect="completionEffect"
                @finished="completionEffect = null"
            />
            <div v-else-if="completionEffect" :class="['completion-effect', `completion-effect-${completionEffect}`]" aria-hidden="true">
                <template v-if="completionEffect === 'balloons'">
                    <span v-for="index in 18" :key="`balloon-${index}`" class="completion-balloon" :style="{ '--i': index }"></span>
                </template>
                <template v-else-if="completionEffect === 'fireworks'">
                    <span v-for="index in 22" :key="`firework-${index}`" class="completion-firework" :style="completionParticleStyle(index, 'firework')"></span>
                </template>
                <template v-else-if="completionEffect === 'glitch'">
                    <div class="completion-glitch-panel">
                        <span>COMPLETATA</span>
                    </div>
                </template>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.wrapped-launch {
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 40px;
    padding: 0 16px;
    border-radius: 999px;
    border: 1px solid #ffe4a8;
    background: linear-gradient(115deg, #ffe9ae, #ffc568);
    color: #59172a;
    box-shadow: inset 0 1px #fff9, 0 3px 12px #9c442326;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
}
nav .wrapped-launch {
    display: inline-flex;
    width: 40px;
    padding: 0;
}
.wrapped-launch:hover { filter: brightness(1.06); }
.wrapped-launch:focus-visible { outline: 3px solid currentColor; outline-offset: 3px; }
@media (prefers-reduced-motion: no-preference) {
    .wrapped-launch svg {
        transform-origin: 50% 85%;
        animation: gift-wiggle 5s ease-in-out infinite;
    }
}
@keyframes gift-wiggle {
    0%, 18%, 100% { transform: none; }
    5% { transform: translateY(-3px) rotate(-13deg); }
    10% { transform: translateY(-2px) rotate(11deg); }
    14% { transform: rotate(-5deg); }
}
</style>
