<script setup>
import ClearFormattingButton from '@/Components/ClearFormattingButton.vue';
import AttendanceClosures from '@/Components/AttendanceClosures.vue';
import { matchesSearch } from '@/utils/search';
import GoogleCalendarPanel from '@/Components/GoogleCalendarPanel.vue';
import TeamleaderPanel from '@/Components/TeamleaderPanel.vue';
import GmailRequestsPanel from '@/Components/GmailRequestsPanel.vue';
import SyncedMeetingDetails from '@/Components/SyncedMeetingDetails.vue';
import { clientOptions } from '@/utils/clientOptions';
import ClientSelect from '@/Components/ClientSelect.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AttendanceReport from './AttendanceReport.vue';
import AppDateInput from '@/Components/AppDateInput.vue';
import AppDateRangeInput from '@/Components/AppDateRangeInput.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppTimeInput from '@/Components/AppTimeInput.vue';
import ClearableSearchInput from '@/Components/ClearableSearchInput.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import TaskMentions from '@/Components/TaskMentions.vue';
import DriveAttachments from '@/Components/DriveAttachments.vue';
import ReportSyncPanel from '@/Components/ReportSyncPanel.vue';
import ApiConnectionsPanel from '@/Components/ApiConnectionsPanel.vue';
import { addDays, daysBetween, movedTaskDates } from '@/utils/calendarTaskDates';
import {
    ROLE_LABELS,
    activityText as formatActivityText,
    dateIt,
    dateTimeIt,
    displayValue,
    money,
    plainText,
    shortDateIt,
} from '@/utils/formatters';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Archive,
    Bold,
    Briefcase,
    Building2,
    CalendarClock,
    CalendarDays,
    CalendarX2,
    ChevronDown,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock,
    Copy,
    CopyPlus,
    DatabaseBackup,
    ExternalLink,
    FileText,
    FileUp,
    Filter,
    GitBranch,
    GripVertical,
    Heading3,
    Italic,
    Link2,
    List,
    ListOrdered,
    Mail,
    MoreHorizontal,
    PanelsTopLeft,
    Pencil,
    Plus,
    Printer,
    Quote,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    Settings,
    ShieldCheck,
    TrendingUp,
    Trash2,
    Underline,
    UserCog,
    UserPlus,
    UserRound,
    Users,
    WandSparkles,
    X,
} from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useCalendarRealtime } from '@/composables/useCalendarRealtime';

const props = defineProps({
    section: String,
    title: String,
    description: String,
    columns: Array,
    fields: Array,
    rows: Array,
    calendarRealtime: Object,
    absencePagination: Object,
    absenceTodayRequests: Array,
    clients: Array,
    projects: Array,
    services: Array,
    users: Array,
    taskDependencyOptions: Array,
    projectTemplates: Array,
    clientStats: Object,
    clientArchive: Boolean,
    clientPagination: Object,
    projectArchive: Boolean,
    organizationOptions: Array,
    emailSettings: Object,
    figmaSettings: Object,
    githubSettings: Object,
    airmailSettings: Object,
    reportSettings: Object,
    backupRuns: Array,
    rolePermissionMatrix: Object,
    sectionAvailability: Array,
    testingSitesManagersEnabled: Boolean,
    auditLogs: Array,
    auditFilters: Object,
    auditAreas: Array,
    archiveRequests: Array,
    attendanceSettings: Object,
    attendanceHolidays: Array,
    attendanceClosures: Array,
    attendanceEntries: Array,
    attendanceEntryCount: Number,
    attendanceAvailability: Array,
    canViewAbsencePresence: Boolean,
    canViewAbsenceReports: Boolean,
    attendanceTeamUsers: Array,
    attendanceReport: Object,
    attendanceTeams: Array,
    attendanceEvents: Array,
    calendarHolidays: Object,
    taskHolidayRanges: Array,
    serviceName: String,
});

const AUTOSAVE_IDLE_DELAY = 2500;

function autosaveDelay(delay = AUTOSAVE_IDLE_DELAY) {
    return Number(delay) > 0 ? Number(delay) : AUTOSAVE_IDLE_DELAY;
}

const editing = ref(null);
const formOpen = ref(false);
const deleteTarget = ref(null);
const deleteTargetAction = ref(null);
const deleteConfirmText = ref('');
const archiveReason = ref('');
const archiveReviewTarget = ref(null);
const archiveReviewDecision = ref('approved');
const archiveReviewNote = ref('');
const auditTo = ref(props.auditFilters?.to || new Date().toISOString().slice(0, 10));
const auditFrom = ref(props.auditFilters?.from || new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10));
const auditArea = ref(props.auditFilters?.area || '');
const auditUser = ref(props.auditFilters?.user || '');
const auditResult = ref(props.auditFilters?.result || '');
const restoreTarget = ref(null);
const restoreConfirmText = ref('');
const updateDrafts = ref({});
const savingUpdateKeys = ref([]);
const page = usePage();
const currentRole = computed(() => page.props.auth?.user?.role || 'guest');
const isGuest = computed(() => page.props.auth?.user?.role === 'guest');
const isEditor = computed(() => currentRole.value === 'editor');
const isSuperadmin = computed(() => currentRole.value === 'superadmin');
const permissions = computed(() => page.props.auth?.user?.permissions || []);

function hasPermission(permission) {
    return isSuperadmin.value || permissions.value.includes(permission);
}

function sectionPermission(action) {
    if (props.section === 'settings') return 'settings.manage';
    if (props.section.startsWith('updates-')) {
        return `updates.${action === 'view' ? 'view' : 'manage'}`;
    }

    const area = {
        clients: 'clients',
        projects: 'projects',
        tasks: 'tasks',
        calendar: 'tasks',
        users: 'users',
        absences: 'absences',
        modules: 'modules',
    }[props.section];

    if (!area) return null;
    if (['users', 'absences', 'modules'].includes(area)) {
        return `${area}.${action === 'view' ? 'view' : 'manage'}`;
    }

    return `${area}.${action}`;
}

const canWrite = computed(() => {
    if (!props.fields.length) return false;
    const permission = sectionPermission('update');
    return permission ? hasPermission(permission) : false;
});
const canCreate = computed(() => {
    const permission = sectionPermission('create');
    return permission ? hasPermission(permission) : false;
});
const absenceStatus = ref(new URLSearchParams(window.location.search).get('status') || 'all');
const absencePageLoading = ref(false);
const absenceWorkspaceTab = ref(new URLSearchParams(window.location.search).get('tab') === 'reports' ? 'reports' : 'overview');
const absencePageNumbers = computed(() => {
    const last = props.absencePagination?.lastPage || 1;
    const current = props.absencePagination?.currentPage || 1;
    const start = Math.max(1, Math.min(current - 2, last - 4));
    return Array.from({ length: Math.min(5, last) }, (_, index) => start + index);
});

function loadAbsencePage(pageNumber, status = absenceStatus.value) {
    const last = props.absencePagination?.lastPage || 1;
    if (absencePageLoading.value || pageNumber < 1 || (status === absenceStatus.value && pageNumber > last)) return;
    absenceStatus.value = status;
    router.get(route('absences.index'), {
        ...(status !== 'all' ? { status } : {}),
        page: pageNumber,
    }, {
        only: ['rows', 'absencePagination'],
        preserveState: true,
        preserveScroll: true,
        onStart: () => { absencePageLoading.value = true; },
        onFinish: () => { absencePageLoading.value = false; },
    });
}
watch(() => page.url, (url) => {
    if (props.section === 'absences') absenceStatus.value = new URLSearchParams(String(url).split('?')[1] || '').get('status') || 'all';
});
const attendanceWeek = ref(0);
const visibleAttendanceWeek = computed(() => (props.attendanceAvailability || []).slice(attendanceWeek.value * 7, attendanceWeek.value * 7 + 7));
const attendanceWeekLabel = computed(() => {
    const days = visibleAttendanceWeek.value;
    return days.length ? `${dateIt(days[0].date)} – ${dateIt(days[days.length - 1].date)}` : '';
});
const attendanceEntryRows = ref(props.attendanceEntries || []);
const attendanceEntryTotal = ref(props.attendanceEntryCount || 0);
const attendanceRegistryLoading = ref(null);
const attendanceRegistryError = ref('');
watch(() => props.attendanceEntries, (rows) => { attendanceEntryRows.value = rows || []; attendanceEntryTotal.value = props.attendanceEntryCount || 0; });
async function loadAttendanceRegistry(kind) {
    if (attendanceRegistryLoading.value) return;
    const rows = attendanceEntryRows;
    const total = attendanceEntryTotal;
    if (rows.value.length >= Math.min(total.value, 200)) return;
    attendanceRegistryLoading.value = kind;
    attendanceRegistryError.value = '';
    try {
        const response = await fetch(route('attendance.registry', { kind, offset: rows.value.length, limit: Math.min(50, 200 - rows.value.length) }), { credentials: 'same-origin' });
        if (!response.ok) throw new Error('Impossibile caricare altre registrazioni.');
        const data = await response.json();
        rows.value = [...rows.value, ...(data.rows || [])];
        total.value = data.total || 0;
    } catch (error) {
        attendanceRegistryError.value = error.message;
    } finally {
        attendanceRegistryLoading.value = null;
    }
}
const attendanceApprovalTypes = [
    { value: 'vacation', label: 'Ferie' }, { value: 'permission', label: 'Permessi' },
    { value: 'sickness', label: 'Malattia' }, { value: 'late', label: 'Ritardi' },
    { value: 'smart_working', label: 'Smart working' }, { value: 'other', label: 'Altre assenze' },
    { value: 'travel', label: 'Trasferte' }, { value: 'recovery', label: 'Recuperi' },
];
const attendanceSettingsForm = useForm({
    default_daily_minutes: props.attendanceSettings?.default_daily_minutes || 480,
    working_days: props.attendanceSettings?.working_days || [1, 2, 3, 4, 5],
    approvers: Object.fromEntries(['vacation', 'permission', 'sickness', 'late', 'smart_working', 'other', 'travel', 'recovery'].map((type) => [type, props.attendanceSettings?.approvers?.[type] || 'superadmin'])),
});
const attendanceHolidayForm = useForm({ start_day: '', end_day: '', name: '', recurs_annually: true });
const attendanceEntryForm = useForm({ user_id: '', day: new Date().toISOString().slice(0, 10), cause: 'adjustment', minutes: 480, note: '' });
const attendanceEntryCauses = [
    { value: 'adjustment', label: 'Rettifica ore lavorate' }, { value: 'actual', label: 'Presenza registrata (storica)' }, { value: 'overtime', label: 'Straordinario' },
    { value: 'time_bank', label: 'Banca ore' }, { value: 'recovery', label: 'Recupero' }, { value: 'travel', label: 'Trasferta' },
];
const attendanceEntryOptions = attendanceEntryCauses.filter((cause) => cause.value !== 'actual');
const attendanceWeekdays = [{ value: 1, label: 'Lun' }, { value: 2, label: 'Mar' }, { value: 3, label: 'Mer' }, { value: 4, label: 'Gio' }, { value: 5, label: 'Ven' }, { value: 6, label: 'Sab' }, { value: 7, label: 'Dom' }];
const attendanceUserOptions = computed(() => (props.attendanceTeamUsers || []).map((user) => ({ value: user.id, label: user.name })));
function toggleAttendanceDay(day) {
    attendanceSettingsForm.working_days = attendanceSettingsForm.working_days.includes(day)
        ? attendanceSettingsForm.working_days.filter((value) => value !== day)
        : [...attendanceSettingsForm.working_days, day].sort();
}
function saveAttendanceSettings() { attendanceSettingsForm.put(route('attendance.settings.update'), { preserveScroll: true }); }
function addAttendanceHoliday() {
    attendanceHolidayForm.post(route('attendance.holidays.store'), { preserveScroll: true, onSuccess: () => attendanceHolidayForm.reset() });
}
function toggleAttendanceHolidayRecurrence(holiday) {
    router.patch(route('attendance.holidays.update', holiday.id), { recurs_annually: !holiday.recurs_annually }, { preserveScroll: true });
}
function saveAttendanceEntry() { attendanceEntryForm.post(route('attendance.entries.store'), { preserveScroll: true }); }
function requestAttendanceDelete(item, routeName, key) {
    deleteTarget.value = { ...item, name: item.name || item.note || item.code || 'registrazione' };
    deleteTargetAction.value = () => router.delete(route(routeName, item[key]), { preserveScroll: true, onFinish: cancelDelete });
    deleteConfirmText.value = '';
}
const absenceDrafts = ref({});
const absenceAutosaveTimers = {};
const currentCalendarDate = ref(new Date());
const calendarType = ref('all');
const calendarUserIds = ref(page.props.auth?.user?.id ? [page.props.auth.user.id] : []);
const calendarUnassignedOnly = ref(false);
const calendarPeopleMenu = ref(null);
const calendarPeopleMenuOpen = ref(false);
const calendarPeopleMenuStyle = ref({});
const compactWeekend = ref(true);
const calendarCreateDate = ref(null);
const calendarCreateMenuStyle = ref({});
const calendarDraggedTask = ref(null);
const calendarMoveError = ref('');
const calendarDropDate = ref(null);
const expandedCalendarDays = ref([]);
const calendarTaskPanelOpen = ref(false);
const calendarTaskPanel = ref(null);
const calendarRowOverrides = ref({});
const calendarTaskParentStack = ref([]);
const calendarTaskPanelMode = ref('edit');
const calendarTaskPanelClosedByUser = ref(false);
const calendarTaskDrawerBody = ref(null);
const calendarScrollArea = ref(null);
let calendarScrollResetting = false;
let calendarScrollTimer = null;
const calendarTaskAutosaveState = ref('idle');
const calendarTaskAutosaveError = ref('');
let calendarTaskAutosaveTimer = null;
let calendarTaskAutosaveSequence = 0;
const calendarTaskDescriptionEditor = ref(null);
const calendarSubtaskDrafts = ref({});
const calendarSubtaskAutosaveStates = ref({});
const calendarSubtaskAutosaveErrors = ref({});
const calendarCommentDrafts = ref({});
const calendarCommentAutosaveStates = ref({});
const calendarCommentAutosaveErrors = ref({});
const calendarEditingCommentId = ref(null);
const calendarTaskFeedTab = ref('comments');
const calendarShowAllComments = ref(false);
const calendarShowAllActivity = ref(false);
const calendarTaskActionMenuOpen = ref(false);
const calendarTaskActionMenuStyle = ref({});
const calendarSubtaskAutosaveTimers = {};
const calendarSubtaskAutosaveSequences = {};
const calendarCommentAutosaveTimers = {};
const calendarCommentAutosaveSequences = {};
let calendarBodyOverflow = '';
const taskWeekStart = ref(startOfWeek(new Date()));
const taskSearch = ref('');
const taskUserIds = ref(page.props.auth?.user?.id ? [page.props.auth.user.id] : []);
const taskUnassignedOnly = ref(false);
const taskUserFilterOpen = ref(false);
const taskUserFilterStyle = ref({});
function toggleTaskUserFilter(event) {
    const nextOpen = !taskUserFilterOpen.value;
    if (nextOpen) requestFloatingUiClose();
    taskUserFilterStyle.value = dropdownMenuStyleFromEvent(event, 320);
    taskUserFilterOpen.value = nextOpen;
}
function toggleTaskFilterUser(id) {
    taskUnassignedOnly.value = false;
    taskUserIds.value = taskUserIds.value.includes(id) ? taskUserIds.value.filter((value) => value !== id) : [...taskUserIds.value, id];
}
const taskPeriod = ref('week');
const taskStatus = ref('all');
const taskPriority = ref('all');
const taskType = ref('all');
const clientSearch = ref('');
const clientService = ref('all');
const clientSort = ref(['name_asc', 'name_desc', 'created_desc'].includes(new URLSearchParams(window.location.search).get('sort')) ? new URLSearchParams(window.location.search).get('sort') : 'name_asc');
const projectSearch = ref('');
const projectStatus = ref('all');
watch(() => props.projectArchive, () => { projectStatus.value = 'all'; });
const projectSort = ref(['name_asc', 'name_desc', 'created_asc', 'created_desc'].includes(new URLSearchParams(window.location.search).get('sort')) ? new URLSearchParams(window.location.search).get('sort') : 'created_desc');
const projectUserIds = ref([]);

watch(projectSort, (sort) => {
    if (props.section !== 'projects') return;
    router.get(route(props.projectArchive ? 'projects.archive' : 'projects.index'), { sort }, { only: ['rows'], preserveState: true, preserveScroll: true, replace: true });
});
const projectPeopleMenu = ref(null);
const projectPeopleMenuOpen = ref(false);
const taskPeopleMenu = ref(null);
const taskPeopleMenuOpen = ref(null);
const taskSearchSelectOpen = ref(null);
const taskSearchSelectQueries = ref({
    project_id: '',
    client_id: '',
    service_id: '',
    priority: '',
});
const taskDescriptionEditor = ref(null);
const requestedSettingsTab = new URLSearchParams(window.location.search).get('tab');
const settingsTab = ref(['personalizzazione', 'smtp', 'figma', 'backup', 'ruoli', 'sezioni', 'log', 'gestione'].includes(requestedSettingsTab) || (['github', 'airmail', 'report', 'api', 'google-calendar', 'teamleader', 'gmail'].includes(requestedSettingsTab) && isSuperadmin.value) ? requestedSettingsTab : 'personalizzazione');
const eventThemeOptions = [
    { id: 'standard', label: 'Standard' },
    { id: 'halloween', label: 'Halloween' },
    { id: 'natale', label: 'Natale' },
    { id: 'pasqua', label: 'Pasqua' },
    { id: 'estate', label: 'Estate' },
];
const selectedEventTheme = ref(page.props.eventThemeSettings?.global || 'standard');
const eventThemeScope = ref('global');
const savedEventTheme = computed(() => eventThemeScope.value === 'personal' ? page.props.eventThemeSettings?.personal : page.props.eventThemeSettings?.global);
const personalThemeActive = computed(() => page.props.eventThemeSettings?.personal != null);
const eventThemeUnchanged = computed(() => selectedEventTheme.value === savedEventTheme.value && !(eventThemeScope.value === 'global' && personalThemeActive.value));
const eventThemeSaving = ref(false);
watch([eventThemeScope, () => page.props.eventThemeSettings], () => {
    selectedEventTheme.value = savedEventTheme.value ?? page.props.eventThemeSettings?.global ?? 'standard';
});

function saveEventTheme(scope = eventThemeScope.value) {
    eventThemeSaving.value = true;
    router.put(route('settings.event-theme.update'), { theme: selectedEventTheme.value, scope }, {
        preserveScroll: true,
        onFinish: () => { eventThemeSaving.value = false; },
    });
}
const organizationDrafts = ref({ department: '', office: '' });
const organizationEditingId = ref(null);
const organizationEditingName = ref('');
const organizationError = ref('');
const organizationSaving = ref(false);

function addOrganizationOption(type) {
    const name = organizationDrafts.value[type]?.trim();
    if (!name) return;
    organizationError.value = '';
    organizationSaving.value = true;
    router.post(route('settings.organization-options.store'), { type, name }, {
        preserveScroll: true,
        onSuccess: () => { organizationDrafts.value[type] = ''; },
        onError: errors => { organizationError.value = errors.name || 'Impossibile aggiungere la voce.'; },
        onFinish: () => { organizationSaving.value = false; },
    });
}

function saveOrganizationOption(id) {
    const name = organizationEditingName.value.trim();
    if (!name) return;
    organizationError.value = '';
    organizationSaving.value = true;
    router.put(route('settings.organization-options.update', id), { name }, {
        preserveScroll: true,
        onSuccess: () => { organizationEditingId.value = null; },
        onError: errors => { organizationError.value = errors.name || 'Impossibile modificare la voce.'; },
        onFinish: () => { organizationSaving.value = false; },
    });
}

function removeOrganizationOption(item) {
    if (!window.confirm(`Rimuovere "${item.name}"?`)) return;
    organizationError.value = '';
    organizationSaving.value = true;
    router.delete(route('settings.organization-options.destroy', item.id), {
        preserveScroll: true,
        onError: errors => { organizationError.value = errors.organization_option || 'Impossibile rimuovere la voce.'; },
        onFinish: () => { organizationSaving.value = false; },
    });
}
const sectionSwitchSaving = ref(null);
const rolePermissionDraft = ref(JSON.parse(JSON.stringify(props.rolePermissionMatrix?.values || {})));
const rolePermissionsSaving = ref(false);
const userRoleFilter = ref('all');

const calendarTypeOptions = [
    { value: 'all', label: 'Tutti i tipi' },
    { value: 'task', label: 'Task' },
    { value: 'ongoing', label: 'Continuativa' },
    { value: 'meeting', label: 'Meeting' },
];
const projectStatusOptions = [
    { value: 'all', label: 'Tutti gli stati' },
    { value: 'active', label: 'Attivi' },
    { value: 'completed', label: 'Completati' },
    { value: 'on_hold', label: 'In pausa' },
];
const taskStatusOptions = [
    { value: 'all', label: 'Stati' },
    { value: 'todo', label: 'Da fare' },
    { value: 'in_progress', label: 'In corso' },
    { value: 'in_review', label: 'Review' },
    { value: 'done', label: 'Fatte' },
];
const taskPriorityOptions = [
    { value: 'all', label: 'Priorità' },
    { value: 'urgent', label: 'Urgente' },
    { value: 'high', label: 'Alta' },
    { value: 'medium', label: 'Media' },
    { value: 'low', label: 'Bassa' },
];
const taskTypeOptions = [
    { value: 'all', label: 'Tipi' },
    { value: 'task', label: 'Task' },
    { value: 'project', label: 'Progetto' },
    { value: 'ongoing', label: 'Continuativa' },
    { value: 'meeting', label: 'Meeting' },
];
const taskEditTypeOptions = [
    { value: 'project', label: 'Task' },
    { value: 'ongoing', label: 'Continuativa' },
    { value: 'meeting', label: 'Meeting' },
];
const recurrenceUnitOptions = [
    { value: 'week', label: 'Settimana' },
    { value: 'month', label: 'Mese' },
];
const recurrenceModeOptions = [
    { value: 'fixed', label: 'Fissa' },
    { value: 'relative', label: 'Relativa' },
];
const updateCadenceOptions = [
    { value: '', label: 'Seleziona' },
    { value: 'on_request', label: 'Su richiesta' },
    { value: 'weekly', label: 'Settimanale' },
    { value: 'biweekly', label: 'Bisettimanale' },
    { value: 'monthly', label: 'Mensile' },
];


const emailSettingDefaults = {
    smtp_enabled: false,
    smtp_host: '',
    smtp_port: '',
    smtp_username: '',
    smtp_password: '',
    smtp_password_saved: false,
    smtp_secure: true,
    smtp_from_email: '',
    smtp_from_name: '',
    smtp_reply_to: '',
    pec_username: '',
    pec_password: '',
    pec_password_saved: false,
};

const toBoolean = (value) => value === true || value === 1 || value === '1' || value === 'true';
const emailSettingsInitial = {
    ...emailSettingDefaults,
    ...(props.emailSettings || {}),
    smtp_enabled: toBoolean(props.emailSettings?.smtp_enabled),
    smtp_secure: props.emailSettings ? toBoolean(props.emailSettings.smtp_secure) : true,
    smtp_password_saved: toBoolean(props.emailSettings?.smtp_password_saved),
    pec_password_saved: toBoolean(props.emailSettings?.pec_password_saved),
};

const emailSettingsForm = useForm({
    ...emailSettingsInitial,
    smtp_password: '',
    pec_password: '',
});
const testEmailForm = useForm({
    recipient: '',
});
const figmaSettingsForm = useForm({
    team_id: props.figmaSettings?.team_id || '',
    token: '',
    token_saved: toBoolean(props.figmaSettings?.token_saved),
    token_expires_at: props.figmaSettings?.token_expires_at || '',
    token_days_remaining: props.figmaSettings?.token_days_remaining ?? null,
});
const figmaTestForm = useForm({});
const githubSettingsForm = useForm({ token: '' });
const githubTestForm = useForm({});
const airmailSettingsForm = useForm({ password: '' });
const airmailTestForm = useForm({});

const routeBase = computed(() => {
    if (props.section === 'settings') return 'settings';
    return props.section;
});

const defaults = computed(() => {
    const base = Object.fromEntries(props.fields.map((field) => {
        if (field.type === 'checkbox') return [field.name, field.name !== 'recurring_enabled'];
        if (field.name === 'status' && props.section === 'projects') return [field.name, 'active'];
        if (field.name === 'status' && props.section === 'tasks') return [field.name, 'todo'];
        if (field.name === 'priority') return [field.name, 'medium'];
        if (field.name === 'task_type') return [field.name, 'project'];
        if (field.name === 'recurring_interval_value') return [field.name, 1];
        if (field.name === 'recurring_interval_unit') return [field.name, 'week'];
        if (field.name === 'recurring_mode') return [field.name, 'fixed'];
        if (field.name === 'recurring_weekday') return [field.name, 1];
        if (field.name === 'recurring_month_day') return [field.name, 1];
        if (field.name === 'color') return [field.name, '#2563eb'];
        return [field.name, ''];
    }));

    if (props.section === 'tasks') {
        base.assignee_ids = page.props.auth?.user?.id ? [page.props.auth.user.id] : [];
        base.follower_ids = [];
        base.dependency_ids = [];
        base.dependent_ids = [];
    }
    if (props.section === 'projects') {
        base.template_id = '';
        base.template_start_date = new Date().toISOString().slice(0, 10);
    }

    return base;
});

const form = useForm({ ...defaults.value });
const formDependencyToAdd = ref('');
const formDependencyDirection = ref('blocked_by');
const calendarTaskForm = useForm({
    id: '',
    title: '',
    description: '',
    project_id: '',
    client_id: '',
    service_id: '',
    task_type: 'project',
    status: 'todo',
    priority: 'medium',
    start_date: '',
    due_date: '',
    due_time: '',
    location: '',
    recurring_enabled: false,
    recurring_interval_value: 1,
    recurring_interval_unit: 'week',
    recurring_mode: 'fixed',
    recurring_weekday: 1,
    recurring_month_day: 1,
    assignee_ids: [],
    follower_ids: [],
    dependency_ids: [],
    dependent_ids: [],
});
const calendarDependencyToAdd = ref('');
const calendarDependencyDirection = ref('blocked_by');
const calendarSubtaskForm = useForm({
    title: '',
    priority: 'medium',
    due_date: '',
    assignee_ids: [],
});
const calendarCreateSubtaskAssigneeIds = ref(page.props.auth?.user?.id ? [page.props.auth.user.id] : []);
const calendarSubtaskAssigneeMenuOpen = ref(null);
const calendarSubtaskAssigneeMenuStyle = ref({});
const calendarSubtaskCreateAssigneeMenuOpen = ref(false);
const calendarSubtaskCreateAssigneeMenuStyle = ref({});
const calendarSubtaskStatusPulse = ref(null);
const calendarDraggedSubtaskId = ref(null);
const calendarSubtaskDropTarget = ref(null);
const calendarSubtaskDropPlacement = ref(null);
const calendarTaskStatusPulse = ref(false);
const calendarCommentForm = useForm({
    content: '',
});
const taskCreateTypeLabels = {
    project: 'Task',
    task: 'Task',
    ongoing: 'Continuativa',
    meeting: 'Meeting',
};
const projectColors = ['#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0891b2', '#475569'];

function normalizeHexColor(value, fallback = '#2563eb') {
    const color = String(value || '').trim();
    if (/^#[0-9a-f]{6}$/i.test(color)) return color;
    if (/^#[0-9a-f]{3}$/i.test(color)) {
        return `#${color.slice(1).split('').map((char) => char + char).join('')}`;
    }
    return fallback;
}

function hexToRgb(value) {
    const hex = normalizeHexColor(value).slice(1);
    return {
        r: parseInt(hex.slice(0, 2), 16),
        g: parseInt(hex.slice(2, 4), 16),
        b: parseInt(hex.slice(4, 6), 16),
    };
}

function isLightColor(value) {
    const { r, g, b } = hexToRgb(value);
    const luminance = ((0.2126 * r) + (0.7152 * g) + (0.0722 * b)) / 255;
    return luminance > 0.62;
}

function projectCardStyle(project) {
    const backgroundColor = normalizeHexColor(project.color, '#64748b');
    const light = isLightColor(backgroundColor);

    return {
        backgroundColor,
        color: light ? '#111827' : '#ffffff',
        borderColor: light ? 'rgba(17, 24, 39, 0.14)' : 'rgba(255, 255, 255, 0.24)',
        boxShadow: light ? '0 18px 40px rgba(28, 42, 73, 0.12)' : '0 18px 40px rgba(15, 23, 42, 0.22)',
    };
}

function projectCardMutedStyle(project) {
    return {
        color: isLightColor(project.color || '#64748b') ? 'rgba(17, 24, 39, 0.68)' : 'rgba(255, 255, 255, 0.78)',
    };
}

function projectCardChipStyle(project) {
    const light = isLightColor(project.color || '#64748b');

    return {
        color: light ? '#111827' : '#ffffff',
        borderColor: light ? 'rgba(17, 24, 39, 0.14)' : 'rgba(255, 255, 255, 0.28)',
        backgroundColor: light ? 'rgba(255, 255, 255, 0.46)' : 'rgba(255, 255, 255, 0.16)',
    };
}
const settingsTabs = [
    ['personalizzazione', 'Personalizzazione', Building2],
    ['smtp', 'SMTP', Mail],
    ['figma', 'Figma', PanelsTopLeft],
    ['google-calendar', 'Google Calendar', CalendarDays],
    ['teamleader', 'Teamleader', CalendarDays],
    ['gmail', 'Gmail', Mail],
    ['github', 'GitHub', GitBranch],
    ['airmail', 'Airmail', Send],
    ['report', 'LU3G Report', RefreshCw],
    ['api', 'API e webhook', ShieldCheck],
    ['backup', 'Backup', DatabaseBackup],
    ['ruoli', 'Ruoli', ShieldCheck],
    ['sezioni', 'Sezioni', PanelsTopLeft],
    ['log', 'Log', FileText],
    ['gestione', 'Servizi', Settings],
];
const settingsGroups = [
    { id: 'aspetto', label: 'Aspetto', icon: WandSparkles, tabs: ['personalizzazione'] },
    { id: 'integrazioni', label: 'Integrazioni', icon: PanelsTopLeft, tabs: ['smtp', 'figma', 'google-calendar', 'teamleader', 'gmail', 'github', 'airmail', 'report', 'api'] },
    { id: 'accessi', label: 'Accessi', icon: ShieldCheck, tabs: ['ruoli', 'sezioni'] },
    { id: 'sistema', label: 'Sistema', icon: DatabaseBackup, tabs: ['backup', 'log'] },
    { id: 'servizi', label: 'Servizi', icon: Settings, tabs: ['gestione'] },
];
const settingsGroup = computed(() => settingsGroups.find(group => group.tabs.includes(settingsTab.value)) || settingsGroups[0]);
const settingsSubtabs = computed(() => settingsTabs.filter(tab => settingsGroup.value.tabs.includes(tab[0])
    && (!['github', 'airmail', 'report', 'api', 'google-calendar', 'teamleader', 'gmail'].includes(tab[0]) || isSuperadmin.value)));

function updateSectionVisibility(section) {
    sectionSwitchSaving.value = section.key;
    router.patch(route('settings.sections.update', section.key), { enabled: !section.enabled }, {
        preserveScroll: true,
        onFinish: () => { sectionSwitchSaving.value = null; },
    });
}

function saveRolePermissions() {
    rolePermissionsSaving.value = true;
    router.put(route('settings.roles.update'), { permissions: rolePermissionDraft.value }, {
        preserveScroll: true,
        onFinish: () => { rolePermissionsSaving.value = false; },
    });
}

function rolePermissionChecked(role, permission) {
    return Boolean(rolePermissionDraft.value?.[role]?.[permission]);
}

function setRolePermission(role, permission, allowed) {
    rolePermissionDraft.value[role] ||= {};
    rolePermissionDraft.value[role][permission] = allowed;
}

const auditAreaLabels = {
    clients: 'Clienti',
    projects: 'Progetti',
    tasks: 'Attività',
    absences: 'Assenze',
    attendance: 'Presenze',
    documents: 'Documenti',
    'document-messages': 'Messaggi',
    'document-groups': 'Gruppi documenti',
    passwords: 'Password',
    favorites: 'Preferiti',
    modules: 'Moduli',
    'ai-agency': 'Agenzia AI',
    updates: 'Aggiornamenti',
    users: 'Utenti',
    settings: 'Impostazioni',
    profile: 'Profilo',
};

function auditAreaLabel(log) {
    const routeRoot = String(log.route_name || '').split('.')[0];
    if (routeRoot.startsWith('updates-') || String(log.area || '').startsWith('updates-')) return 'Aggiornamenti';
    return auditAreaLabels[routeRoot] || auditAreaLabels[log.area] || 'Sistema';
}

function auditActivityText(log) {
    const route = String(log.route_name || '');
    const exact = {
        'users.status.update': 'ha aggiornato lo stato di un utente',
        'users.archive-requests.store': 'ha richiesto l’archiviazione di un utente',
        'users.archive-requests.review': 'ha valutato una richiesta di archiviazione',
        'users.physical-destroy': 'ha eliminato fisicamente un account archiviato',
        'settings.roles.update': 'ha aggiornato i permessi dei ruoli',
        'settings.backup.run': 'ha creato un backup',
        'settings.backup.restore': 'ha ripristinato un backup',
        'settings.email.test': 'ha inviato un’email di prova',
        'tasks.status.update': 'ha aggiornato lo stato di una task',
        'tasks.people.sync': 'ha aggiornato le persone di una task',
        'tasks.dependencies.sync': 'ha aggiornato le dipendenze di una task',
        'absences.status.update': 'ha aggiornato una richiesta di assenza',
        'documents.read': 'ha segnato un documento come letto',
        'document-messages.read': 'ha segnato un messaggio come letto',
    };
    if (exact[route]) return exact[route];

    const area = auditAreaLabel(log).toLocaleLowerCase('it-IT');
    const verb = {
        creazione: 'ha creato un elemento in',
        modifica: 'ha modificato un elemento in',
        eliminazione: 'ha eliminato un elemento da',
    }[log.action] || 'ha eseguito un’operazione in';
    return `${verb} ${area}`;
}

function auditJson(value) {
    if (!value) return null;
    if (typeof value === 'object') return value;
    try { return JSON.parse(value); } catch { return null; }
}

function auditPermissions(log) {
    return (auditJson(log.permissions_used) || []).map((key) =>
        props.rolePermissionMatrix?.permissions?.find((permission) => permission.key === key)?.label || key,
    );
}

function auditChanges(log) {
    const before = auditJson(log.state_before) || {};
    const after = auditJson(log.state_after) || {};
    return [...new Set([...Object.keys(before), ...Object.keys(after)])].map((field) => ({
        field,
        before: before[field] ?? null,
        after: after[field] ?? null,
    }));
}

const auditFieldLabels = {
    account_status: 'Stato account', suspended_at: 'Sospeso il', archived_at: 'Archiviato il',
    role: 'Ruolo', employment_status: 'Stato rapporto', hire_date: 'Data di assunzione',
    termination_date: 'Data di licenziamento', job_title: 'Qualifica', department: 'Reparto',
    manager_user_id: 'Responsabile', office: 'Sede', weekly_hours: 'Ore settimanali',
    part_time: 'Part-time', part_time_percentage: 'Percentuale part-time',
    smartworking_day: 'Giorno smart working', client_id: 'Cliente', service_id: 'Servizio',
    project_id: 'Progetto', parent_task_id: 'Task genitore', task_type: 'Tipologia',
    status: 'Stato', priority: 'Priorità', start_date: 'Data inizio', due_date: 'Scadenza',
    due_time: 'Ora scadenza', end_date: 'Data fine', start_time: 'Ora inizio',
    end_time: 'Ora fine', type: 'Tipo', category: 'Categoria', audience: 'Destinatari',
    document_year: 'Anno documento', color: 'Colore', city: 'Città', country: 'Paese',
};

function auditFieldLabel(field) {
    const [role, ...permissionParts] = field.split('.');
    if (permissionParts.length) {
        const permission = permissionParts.join('.');
        const label = props.rolePermissionMatrix?.permissions?.find((item) => item.key === permission)?.label || permission;
        return `${roleLabels[role] || role} · ${label}`;
    }
    return auditFieldLabels[field] || field.replaceAll('_', ' ');
}

function auditValue(value) {
    if (value === null || value === undefined) return 'Nessuno';
    if (typeof value === 'boolean') return value ? 'Sì' : 'No';
    return String(value);
}

function auditDateLabel(value) {
    if (!value) return '-';
    const date = new Date(value);
    const day = date.toLocaleDateString('it-IT', { timeZone: 'Europe/Rome' });
    const today = new Date().toLocaleDateString('it-IT', { timeZone: 'Europe/Rome' });
    const yesterday = new Date(Date.now() - 86400000).toLocaleDateString('it-IT', { timeZone: 'Europe/Rome' });
    const prefix = day === today ? 'Oggi' : day === yesterday ? 'Ieri' : day;
    const time = date.toLocaleTimeString('it-IT', { timeZone: 'Europe/Rome', hour: '2-digit', minute: '2-digit' });
    return `${prefix}, ${time}`;
}

const columnLabels = {
    name: 'Nome',
    title: 'Titolo',
    email: 'Email',
    phone: 'Telefono',
    website: 'Sito web',
    status: 'Stato',
    priority: 'Priorità',
    task_type: 'Tipo',
    start_date: 'Inizio',
    due_date: 'Scadenza',
    due_time: 'Ora',
    active: 'Attivo',
    project_name: 'Progetto',
    client_name: 'Cliente',
    service_name: 'Servizio',
    responsible_name: 'Responsabile',
    created_at: 'Creato il',
    updated_at: 'Aggiornato il',
};

function displayColumn(column) {
    return columnLabels[column] || column.replaceAll('_', ' ');
}

const createButtonLabel = computed(() => ({
    clients: 'Nuovo Cliente',
    projects: 'Nuovo Progetto',
    tasks: 'Nuovo Task',
    users: 'Nuovo utente',
    settings: 'Aggiungi servizio',
}[props.section] || 'Nuovo'));

const formTitle = computed(() => {
    if (props.section === 'settings') return editing.value ? 'Modifica servizio' : 'Aggiungi servizio';
    if (props.section === 'tasks' && !editing.value) {
        return `Nuovo ${taskCreateTypeLabels[form.task_type] || 'Task'}`;
    }

    return editing.value ? `Modifica ${createButtonLabel.value.replace(/^Nuovo |^Nuova /, '').toLowerCase()}` : createButtonLabel.value;
});

const modalPanelClass = computed(() => [
    'max-h-[92vh] w-full overflow-y-auto rounded-[var(--radius)] bg-white shadow-xl',
    props.section === 'tasks' ? 'max-w-3xl' : 'max-w-4xl',
]);

const modalFormClass = computed(() => {
    if (props.section === 'tasks') return 'grid gap-3 p-5 md:grid-cols-6';
    if (props.section === 'clients') return 'grid gap-4 p-5 md:grid-cols-3';

    return 'space-y-4 p-5';
});

function modalFieldClass(field) {
    if (props.section !== 'tasks') {
        return field.type === 'textarea' || ['description', 'notes', 'footer_notes'].includes(field.name) ? 'md:col-span-3' : '';
    }

    if (['title', 'description'].includes(field.name)) return 'md:col-span-6';
    if (['project_id', 'client_id', 'service_id', 'priority', 'start_date', 'due_date', 'due_time', 'recurring_enabled', 'recurring_interval_value', 'recurring_interval_unit', 'recurring_mode', 'recurring_weekday', 'recurring_month_day'].includes(field.name)) {
        return 'md:col-span-2';
    }
    if (field.name === 'status') return 'md:col-span-2';
    if (field.name === 'location') return 'md:col-span-2';

    return 'md:col-span-2';
}

hydrateTaskCreateFromUrl();

function optionsFor(field) {
    if (field.type === 'client') return props.clients;
    if (field.type === 'project') return props.projects;
    if (field.type === 'service') return props.services;
    if (field.type === 'user') return props.users;
    return (field.options || []).map((value) => ({ id: value, name: value }));
}

function optionLabel(field, option) {
    return displayValue(option.name);
}

function fieldSelectOptions(field, emptyLabel = 'Seleziona') {
    if (field.type === 'client') return clientOptions(optionsFor(field), field.required ? null : { value: '', label: emptyLabel });
    const options = optionsFor(field).map((option) => ({
        value: option.id,
        label: optionLabel(field, option),
    }));

    return field.required ? options : [{ value: '', label: emptyLabel }, ...options];
}

function objectOptions(source, emptyOption = null) {
    const options = Object.entries(source).map(([value, label]) => ({ value, label }));

    return emptyOption ? [emptyOption, ...options] : options;
}

function namedOptions(source, emptyOption = null) {
    return clientOptions(source, emptyOption);
}

const projectTemplateOptions = computed(() => [
    { value: '', label: 'Nessun modello' },
    ...(props.projectTemplates || []).map((template) => ({
        value: template.id,
        label: template.name,
    })),
]);

function taskDependencyLabel(task) {
    return [task.title, task.client_name, task.due_date ? dateIt(task.due_date) : null]
        .filter(Boolean)
        .join(' · ');
}

const taskDependencyDirectionOptions = [
    { value: 'blocked_by', label: 'Bloccata da' },
    { value: 'blocks', label: 'Blocca' },
];

function taskDependencySelectOptions(currentTaskId = null) {
    const selected = calendarDependencyDirection.value === 'blocks' ? (calendarTaskForm.dependent_ids || []) : (calendarTaskForm.dependency_ids || []);
    const opposite = calendarDependencyDirection.value === 'blocks' ? (calendarTaskForm.dependency_ids || []) : (calendarTaskForm.dependent_ids || []);

    return (props.taskDependencyOptions || [])
        .filter((task) => task.id !== currentTaskId && task.status !== 'done' && !selected.includes(task.id) && !opposite.includes(task.id))
        .map((task) => ({
            value: task.id,
            label: taskDependencyLabel(task),
        }));
}

function formTaskDependencySelectOptions() {
    const selected = formDependencyDirection.value === 'blocks' ? (form.dependent_ids || []) : (form.dependency_ids || []);
    const opposite = formDependencyDirection.value === 'blocks' ? (form.dependency_ids || []) : (form.dependent_ids || []);

    return (props.taskDependencyOptions || [])
        .filter((task) => task.status !== 'done' && !selected.includes(task.id) && !opposite.includes(task.id))
        .map((task) => ({
            value: task.id,
            label: taskDependencyLabel(task),
        }));
}

function selectedFormDependencies() {
    const selected = form.dependency_ids || [];
    const byId = new Map((props.taskDependencyOptions || []).map((task) => [task.id, task]));

    return selected.map((id) => byId.get(id)).filter(Boolean);
}

function selectedFormDependents() {
    const selected = form.dependent_ids || [];
    const byId = new Map((props.taskDependencyOptions || []).map((task) => [task.id, task]));

    return selected.map((id) => byId.get(id)).filter(Boolean);
}

function addFormTaskDependency(taskId) {
    if (!taskId) return;

    if (formDependencyDirection.value === 'blocks') {
        if ((form.dependent_ids || []).includes(taskId) || (form.dependency_ids || []).includes(taskId)) return;

        form.dependent_ids = [...(form.dependent_ids || []), taskId];
    } else {
        if ((form.dependency_ids || []).includes(taskId) || (form.dependent_ids || []).includes(taskId)) return;

        form.dependency_ids = [...(form.dependency_ids || []), taskId];
    }

    formDependencyToAdd.value = '';
}

function removeFormTaskDependency(taskId) {
    form.dependency_ids = (form.dependency_ids || []).filter((id) => id !== taskId);
}

function removeFormTaskDependent(taskId) {
    form.dependent_ids = (form.dependent_ids || []).filter((id) => id !== taskId);
}

function selectedCalendarDependencies() {
    const selected = calendarTaskForm.dependency_ids || [];
    const byId = new Map([...(props.taskDependencyOptions || []), ...(calendarTaskPanel.value?.dependencies || [])].map((task) => [task.id, task]));

    return selected.map((id) => byId.get(id)).filter(Boolean);
}

function selectedCalendarDependents() {
    const selected = calendarTaskForm.dependent_ids || [];
    const byId = new Map([...(props.taskDependencyOptions || []), ...(calendarTaskPanel.value?.dependents || [])].map((task) => [task.id, task]));

    return selected.map((id) => byId.get(id)).filter(Boolean);
}

function syncCalendarTaskDependencies() {
    if (!calendarTaskForm.id) return;

    router.put(route('tasks.dependencies.sync', calendarTaskForm.id), {
        dependency_ids: calendarTaskForm.dependency_ids || [],
        dependent_ids: calendarTaskForm.dependent_ids || [],
    }, {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onSuccess: () => {
            calendarTaskPanel.value = {
                ...(calendarTaskPanel.value || {}),
                dependencies: selectedCalendarDependencies(),
                dependents: selectedCalendarDependents(),
                blocked_dependencies_count: selectedCalendarDependencies().filter((dependency) => dependency.status !== 'done').length,
            };
        },
    });
}

function addCalendarTaskDependency(dependencyId) {
    if (!dependencyId) return;

    if (calendarDependencyDirection.value === 'blocks') {
        if ((calendarTaskForm.dependent_ids || []).includes(dependencyId) || (calendarTaskForm.dependency_ids || []).includes(dependencyId)) return;

        calendarTaskForm.dependent_ids = [...(calendarTaskForm.dependent_ids || []), dependencyId];
    } else {
        if ((calendarTaskForm.dependency_ids || []).includes(dependencyId) || (calendarTaskForm.dependent_ids || []).includes(dependencyId)) return;

        calendarTaskForm.dependency_ids = [...(calendarTaskForm.dependency_ids || []), dependencyId];
    }

    calendarDependencyToAdd.value = '';
    syncCalendarTaskDependencies();
}

function removeCalendarTaskDependency(dependencyId) {
    calendarTaskForm.dependency_ids = (calendarTaskForm.dependency_ids || []).filter((id) => id !== dependencyId);
    syncCalendarTaskDependencies();
}

function removeCalendarTaskDependent(dependentId) {
    calendarTaskForm.dependent_ids = (calendarTaskForm.dependent_ids || []).filter((id) => id !== dependentId);
    syncCalendarTaskDependencies();
}

function blockedDependencyCount(task) {
    return Number(task?.blocked_dependencies_count || (task?.dependencies || []).filter((dependency) => dependency.status !== 'done').length || 0);
}

function isTaskSearchSelect(field) {
    return props.section === 'tasks' && ['project_id', 'client_id', 'service_id', 'priority'].includes(field.name);
}

function taskSearchSelectLabel(field) {
    const selected = optionsFor(field).find((option) => option.id === form[field.name]);

    return selected ? optionLabel(field, selected) : `Seleziona ${field.label.toLowerCase()}`;
}

function taskSearchEmptyLabel(field) {
    return {
        project_id: 'Nessun progetto',
        client_id: 'Nessun cliente',
        service_id: 'Nessun servizio',
    }[field.name] || 'Nessuna selezione';
}

function canClearTaskSearchSelect(field) {
    return field.name !== 'priority' && !field.required
        && !(field.name === 'project_id' && ['task', 'project'].includes(form.task_type));
}

function filteredTaskSearchOptions(field) {
    const query = (taskSearchSelectQueries.value[field.name] || '').trim().toLowerCase();
    const options = optionsFor(field);
    if (!query) return options;

    return options.filter((option) => matchesSearch(optionLabel(field, option), query));
}

function toggleTaskSearchSelect(field) {
    const nextOpen = taskSearchSelectOpen.value === field.name ? null : field.name;
    if (nextOpen) requestFloatingUiClose();
    taskSearchSelectOpen.value = nextOpen;
    taskSearchSelectQueries.value[field.name] = '';
}

function selectTaskSearchOption(field, value) {
    form[field.name] = value;
    taskSearchSelectOpen.value = null;
    taskSearchSelectQueries.value[field.name] = '';
}

function closeTaskSearchSelectOnOutside(event) {
    if (!taskSearchSelectOpen.value) return;
    if (event.target instanceof Element && event.target.closest(`[data-task-search-field="${taskSearchSelectOpen.value}"]`)) return;

    taskSearchSelectOpen.value = null;
}

function shouldShowField(field) {
    if (isUpdatesSection.value) {
        if (field.name === 'report_url') return showUpdateReport.value;
        if (['cadence', 'contact'].includes(field.name)) return showUpdateNewsletter.value;
    }
    if (props.section !== 'tasks') return true;
    if (field.name === 'task_type') return false;
    if (field.name === 'status' && !editing.value) return false;
    if (['recurring_interval_value', 'recurring_interval_unit', 'recurring_mode', 'recurring_weekday', 'recurring_month_day'].includes(field.name)) return false;
    if (field.name === 'location') return form.task_type === 'meeting';
    if (field.name === 'due_time') return form.task_type === 'meeting' || Boolean(form.due_date);
    if (field.name === 'project_id') return ['project', 'task'].includes(form.task_type);
    if (field.name === 'recurring_enabled') return form.task_type !== 'meeting';
    return true;
}

function toggleFormPerson(field, userId) {
    const current = [...(form[field] || [])];
    const index = current.indexOf(userId);
    if (index >= 0) {
        current.splice(index, 1);
    } else {
        current.push(userId);
    }
    form[field] = current;
}

function selectedFormUsers(field) {
    const selected = form[field] || [];
    return (props.users || []).filter((user) => selected.includes(user.id));
}

function taskPeopleLabel(field) {
    const selected = selectedFormUsers(field);
    if (!selected.length) return field === 'assignee_ids' ? 'Nessuna persona' : 'Nessun follower';
    if (selected.length === 1) return selected[0].name || selected[0].email || '1 persona';

    return `${selected.length} persone`;
}

function selectedCalendarTaskUsers(field) {
    const selected = calendarTaskForm[field] || [];

    return (props.users || []).filter((user) => selected.includes(user.id));
}

function calendarSubtaskAssignees(subtaskId) {
    const selected = calendarSubtaskDrafts.value[subtaskId]?.assignee_ids || [];

    return (props.users || []).filter((user) => selected.includes(user.id));
}

function calendarCreateSubtaskAssignees() {
    return (props.users || []).filter((user) => calendarCreateSubtaskAssigneeIds.value.includes(user.id));
}

function toggleCalendarCreateSubtaskAssigneeMenu(event = null) {
    const nextOpen = !calendarSubtaskCreateAssigneeMenuOpen.value;
    if (nextOpen) requestFloatingUiClose();
    calendarSubtaskCreateAssigneeMenuStyle.value = floatingMenuStyleFromEvent(event);
    calendarSubtaskCreateAssigneeMenuOpen.value = nextOpen;
}

function toggleCalendarCreateSubtaskAssignee(userId) {
    const values = [...calendarCreateSubtaskAssigneeIds.value];
    const index = values.indexOf(userId);
    if (index >= 0) {
        values.splice(index, 1);
    } else {
        values.push(userId);
    }
    calendarCreateSubtaskAssigneeIds.value = values;
}

function openInlineDatePicker(event) {
    const input = event.currentTarget?.closest('[data-inline-date]')?.querySelector('input[type="date"]');
    if (!input) return;

    if (typeof input.showPicker === 'function') {
        input.showPicker();
        return;
    }

    input.focus();
    input.click();
}

function startCalendarSubtaskDrag(subtask) {
    calendarDraggedSubtaskId.value = subtask.id;
}

function dragOverCalendarSubtask(targetSubtask, event) {
    if (!calendarDraggedSubtaskId.value || calendarDraggedSubtaskId.value === targetSubtask.id) return;
    const rect = event.currentTarget.getBoundingClientRect();
    calendarSubtaskDropTarget.value = targetSubtask.id;
    calendarSubtaskDropPlacement.value = event.clientY < rect.top + (rect.height / 2) ? 'before' : 'after';
}

function dropCalendarSubtask(targetSubtask) {
    const fromId = calendarDraggedSubtaskId.value;
    const placement = calendarSubtaskDropPlacement.value || 'before';
    calendarDraggedSubtaskId.value = null;
    calendarSubtaskDropTarget.value = null;
    calendarSubtaskDropPlacement.value = null;
    if (!fromId || fromId === targetSubtask.id || !calendarTaskPanel.value) return;

    const current = calendarPanelSubtasks();
    const fromIndex = current.findIndex((subtask) => subtask.id === fromId);
    let toIndex = current.findIndex((subtask) => subtask.id === targetSubtask.id);
    if (fromIndex < 0 || toIndex < 0) return;

    const [moved] = current.splice(fromIndex, 1);
    if (fromIndex < toIndex) toIndex -= 1;
    if (placement === 'after') toIndex += 1;
    current.splice(toIndex, 0, moved);
    calendarTaskPanel.value = {
        ...calendarTaskPanel.value,
        subtasks: current,
    };

    router.put(route('tasks.subtasks.reorder', calendarTaskPanel.value.id), {
        ids: current.map((subtask) => subtask.id),
    }, {
        preserveScroll: true,
        preserveState: true,
    });
}

function endCalendarSubtaskDrag() {
    calendarDraggedSubtaskId.value = null;
    calendarSubtaskDropTarget.value = null;
    calendarSubtaskDropPlacement.value = null;
}

function floatingMenuStyleFromEvent(event, width = 288) {
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    if (!rect) return { right: '1.5rem', top: '50%', transform: 'translateY(-50%)' };

    const left = Math.min(Math.max(12, rect.right - width), window.innerWidth - width - 12);
    const bottom = Math.max(12, window.innerHeight - rect.top + 8);

    return {
        left: `${left}px`,
        bottom: `${bottom}px`,
    };
}

function dropdownMenuStyleFromEvent(event, width = 220) {
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    if (!rect) return { right: '1.5rem', top: '4.5rem' };

    const left = Math.min(Math.max(12, rect.right - width), window.innerWidth - width - 12);
    const top = Math.min(rect.bottom + 8, window.innerHeight - 12);

    return {
        left: `${left}px`,
        top: `${top}px`,
    };
}

function requestFloatingUiClose() {
    window.dispatchEvent(new CustomEvent('centro:close-floating-ui'));
}

function closeCentroIndexFloatingUi() {
    taskUserFilterOpen.value = false;
    calendarCreateDate.value = null;
    calendarTaskActionMenuOpen.value = false;
    calendarSubtaskCreateAssigneeMenuOpen.value = false;
    calendarSubtaskAssigneeMenuOpen.value = null;
    calendarPeopleMenuOpen.value = false;
    projectPeopleMenuOpen.value = false;
    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;
}

function calendarTaskPeopleLabel(field) {
    const selected = selectedCalendarTaskUsers(field);
    if (!selected.length) return field === 'assignee_ids' ? 'Nessuna persona' : 'Nessun follower';
    if (selected.length === 1) return selected[0].name || selected[0].email || '1 persona';

    return `${selected.length} persone`;
}

function toggleCalendarTaskPerson(field, userId) {
    const current = [...(calendarTaskForm[field] || [])];
    const index = current.indexOf(userId);
    if (index >= 0) {
        current.splice(index, 1);
    } else {
        current.push(userId);
    }
    calendarTaskForm[field] = current;
    saveCalendarTaskInline(0);
}

function toggleCalendarSubtaskAssigneeMenu(subtaskId, event = null) {
    const nextOpen = calendarSubtaskAssigneeMenuOpen.value === subtaskId ? null : subtaskId;
    if (nextOpen) requestFloatingUiClose();
    calendarSubtaskAssigneeMenuStyle.value = floatingMenuStyleFromEvent(event);
    calendarSubtaskAssigneeMenuOpen.value = nextOpen;
}

function closeCalendarSubtaskAssigneeMenuOnOutside(event) {
    if (calendarTaskActionMenuOpen.value && !(event.target instanceof Element && event.target.closest('[data-calendar-task-actions-menu]'))) {
        calendarTaskActionMenuOpen.value = false;
    }
    if (calendarSubtaskCreateAssigneeMenuOpen.value && !(event.target instanceof Element && event.target.closest('[data-calendar-subtask-create-assignees]'))) {
        calendarSubtaskCreateAssigneeMenuOpen.value = false;
    }
    if (!calendarSubtaskAssigneeMenuOpen.value) return;
    if (event.target instanceof Element && event.target.closest(`[data-calendar-subtask-assignees="${calendarSubtaskAssigneeMenuOpen.value}"]`)) return;

    calendarSubtaskAssigneeMenuOpen.value = null;
}

function toggleCalendarSubtaskAssignee(subtask, userId) {
    if (!calendarSubtaskDrafts.value[subtask.id]) return;

    const values = [...(calendarSubtaskDrafts.value[subtask.id].assignee_ids || [])];
    const index = values.indexOf(userId);
    if (index >= 0) {
        values.splice(index, 1);
    } else {
        values.push(userId);
    }

    calendarSubtaskDrafts.value = {
        ...calendarSubtaskDrafts.value,
        [subtask.id]: {
            ...calendarSubtaskDrafts.value[subtask.id],
            assignee_ids: values,
        },
    };
    router.put(route('tasks.people.sync', [subtask.id, 'assignees']), {
        user_ids: values,
    }, {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onError: () => {
            calendarSubtaskDrafts.value = {
                ...calendarSubtaskDrafts.value,
                [subtask.id]: {
                    ...calendarSubtaskDrafts.value[subtask.id],
                    assignee_ids: subtask.assignee_ids || [],
                },
            };
        },
    });
}

function toggleTaskPeopleMenu(field) {
    const nextOpen = taskPeopleMenuOpen.value === field ? null : field;
    if (nextOpen) requestFloatingUiClose();
    taskSearchSelectOpen.value = null;
    taskPeopleMenuOpen.value = nextOpen;
}

function closeTaskPeopleMenuOnOutside(event) {
    if (!taskPeopleMenuOpen.value) return;
    if (event.target instanceof Element && event.target.closest(`[data-task-people-field="${taskPeopleMenuOpen.value}"]`)) return;

    taskPeopleMenuOpen.value = null;
}

function openFieldPicker(event, field) {
    if (field.type !== 'date') return;

    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;
    try {
        event.currentTarget?.showPicker?.();
    } catch (error) {
        event.currentTarget?.focus?.();
    }
}

function openDatePicker(event) {
    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;

    try {
        event.currentTarget?.showPicker?.();
    } catch (error) {
        event.currentTarget?.focus?.();
    }
}

function refreshTaskDescriptionEditor() {
    if (props.section !== 'tasks') return;
    nextTick(() => {
        if (!taskDescriptionEditor.value) return;
        if (taskDescriptionEditor.value.innerHTML !== (form.description || '')) {
            taskDescriptionEditor.value.innerHTML = form.description || '';
        }
    });
}

function updateTaskDescriptionFromEditor() {
    form.description = taskDescriptionEditor.value?.innerHTML || '';
}

function runTaskEditorCommand(command, value = null) {
    taskDescriptionEditor.value?.focus();
    document.execCommand(command, false, value);
    updateTaskDescriptionFromEditor();
}

function addTaskEditorLink() {
    const url = window.prompt('URL del link');
    if (!url) return;

    runTaskEditorCommand('createLink', url);
}

function setInlineState(target, id, value) {
    target.value = { ...target.value, [id]: value };
}

function autosaveLabel(state, fallback = '') {
    return {
        queued: 'In attesa',
        saving: 'Salvataggio',
        saved: 'Salvato',
        error: fallback || 'Errore',
    }[state] || '';
}

function refreshCalendarTaskDescriptionEditor() {
    nextTick(() => {
        if (!calendarTaskDescriptionEditor.value) return;
        if (calendarTaskDescriptionEditor.value.innerHTML !== (calendarTaskForm.description || '')) {
            calendarTaskDescriptionEditor.value.innerHTML = calendarTaskForm.description || '';
        }
    });
}

function updateCalendarTaskDescriptionFromEditor() {
    calendarTaskForm.description = calendarTaskDescriptionEditor.value?.innerHTML || '';
    saveCalendarTaskInline();
}

function runCalendarTaskEditorCommand(command, value = null) {
    calendarTaskDescriptionEditor.value?.focus();
    document.execCommand(command, false, value);
    updateCalendarTaskDescriptionFromEditor();
}

function addCalendarTaskEditorLink() {
    const url = window.prompt('URL del link');
    if (!url) return;

    runCalendarTaskEditorCommand('createLink', url);
}

function calendarCommentEditorSelector(commentId = 'new') {
    return `[data-calendar-comment-editor="${commentId}"]`;
}

function calendarCommentEditorElement(commentId = 'new') {
    return document.querySelector(calendarCommentEditorSelector(commentId));
}

function updateCalendarCommentFromEditor(commentId = 'new') {
    const html = calendarCommentEditorElement(commentId)?.innerHTML || '';

    if (commentId === 'new') {
        calendarCommentForm.content = html;
        return;
    }

    if (calendarCommentDrafts.value[commentId]) {
        calendarCommentDrafts.value[commentId].content = html;
    }
}

function refreshCalendarCommentEditor(commentId = 'new') {
    nextTick(() => {
        const editor = calendarCommentEditorElement(commentId);
        if (!editor) return;

        const html = commentId === 'new'
            ? calendarCommentForm.content || ''
            : calendarCommentDrafts.value[commentId]?.content || '';

        if (editor.innerHTML !== html) {
            editor.innerHTML = html;
        }
    });
}

function runCalendarCommentEditorCommand(commentId, command, value = null) {
    const editor = calendarCommentEditorElement(commentId);
    editor?.focus();
    document.execCommand(command, false, value);
    updateCalendarCommentFromEditor(commentId);
}

function addCalendarCommentEditorLink(commentId = 'new') {
    const url = window.prompt('URL del link');
    if (!url) return;

    runCalendarCommentEditorCommand(commentId, 'createLink', url);
}

function setTaskFormType(type) {
    form.task_type = type;
    if (type === 'meeting' && !form.due_time) {
        form.due_time = '09:00';
    }
    if (type === 'meeting') {
        form.recurring_enabled = false;
        form.project_id = '';
    }
    if (type === 'ongoing') {
        form.project_id = '';
    }
    if (type !== 'meeting') {
        form.location = '';
    }
}

function openCreate(patch = {}) {
    editing.value = null;
    form.clearErrors();
    form.defaults({ ...defaults.value });
    form.reset();
    Object.assign(form, { ...defaults.value, ...patch });
    formDependencyToAdd.value = '';
    formDependencyDirection.value = 'blocked_by';
    formOpen.value = true;
    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;
    refreshTaskDescriptionEditor();
}

function resetForm() {
    editing.value = null;
    formOpen.value = false;
    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;
    form.clearErrors();
    form.defaults({ ...defaults.value });
    form.reset();
    Object.assign(form, { ...defaults.value });
    formDependencyToAdd.value = '';
    formDependencyDirection.value = 'blocked_by';
    refreshTaskDescriptionEditor();
}

function hydrateTaskCreateFromUrl() {
    if (props.section !== 'tasks' || typeof window === 'undefined') return;

    const params = new URLSearchParams(window.location.search);
    const create = params.get('create');
    const date = params.get('date');
    const allowedTypes = ['project', 'task', 'ongoing', 'meeting'];

    if (!allowedTypes.includes(create)) return;

    openCreate({
        task_type: create,
        due_date: date || '',
        start_date: '',
        status: 'todo',
        priority: 'medium',
        due_time: create === 'meeting' ? '09:00' : '',
    });

    params.delete('create');
    params.delete('date');
    const nextQuery = params.toString();
    window.history.replaceState({}, '', `${window.location.pathname}${nextQuery ? `?${nextQuery}` : ''}`);
}

function editRow(row) {
    editing.value = row;
    formOpen.value = true;
    taskPeopleMenuOpen.value = null;
    taskSearchSelectOpen.value = null;
    form.clearErrors();
    props.fields.forEach((field) => {
        form[field.name] = row[field.name] ?? (field.type === 'checkbox' ? false : '');
    });
    if (props.section === 'tasks') {
        form.assignee_ids = [...(row.assignee_ids || [])];
        form.follower_ids = [...(row.follower_ids || [])];
        form.dependency_ids = [];
        form.dependent_ids = [];
        formDependencyToAdd.value = '';
        formDependencyDirection.value = 'blocked_by';
        refreshTaskDescriptionEditor();
    }
}

function submit() {
    const name = routeBase.value;
    if (editing.value) {
        form.put(route(`${name}.update`, editing.value.id), {
            preserveScroll: true,
            onSuccess: resetForm,
        });
        return;
    }

    form.post(route(`${name}.store`), {
        preserveScroll: true,
        onSuccess: resetForm,
    });
}


function saveEmailSettings() {
    const hadNewSmtpPassword = Boolean(emailSettingsForm.smtp_password);
    const hadNewPecPassword = Boolean(emailSettingsForm.pec_password);

    emailSettingsForm
        .transform((data) => ({
            smtp_enabled: toBoolean(data.smtp_enabled),
            smtp_host: data.smtp_host || '',
            smtp_port: data.smtp_port || '',
            smtp_username: data.smtp_username || '',
            smtp_password: data.smtp_password || '',
            smtp_secure: toBoolean(data.smtp_secure),
            smtp_from_email: data.smtp_from_email || '',
            smtp_from_name: data.smtp_from_name || '',
            smtp_reply_to: data.smtp_reply_to || '',
            pec_username: data.pec_username || '',
            pec_password: data.pec_password || '',
        }))
        .put(route('settings.email.update'), {
            preserveScroll: true,
            onSuccess: () => {
                emailSettingsForm.smtp_password = '';
                emailSettingsForm.pec_password = '';
                if (hadNewSmtpPassword) emailSettingsForm.smtp_password_saved = true;
                if (hadNewPecPassword) emailSettingsForm.pec_password_saved = true;
            },
        });
}

function sendTestEmail() {
    testEmailForm.post(route('settings.email.test'), {
        preserveScroll: true,
    });
}

watch(() => [figmaSettingsForm.team_id, figmaSettingsForm.token], () => figmaTestForm.clearErrors());

function saveFigmaSettings() {
    const hadNewToken = Boolean(figmaSettingsForm.token);

    figmaSettingsForm
        .transform((data) => ({
            team_id: data.team_id || '',
            token: data.token || '',
        }))
        .put(route('settings.figma.update'), {
            preserveScroll: true,
            onSuccess: () => {
                figmaSettingsForm.token = '';
                if (hadNewToken) {
                    const expiresAt = new Date();
                    expiresAt.setDate(expiresAt.getDate() + 90);
                    figmaSettingsForm.token_saved = true;
                    figmaSettingsForm.token_expires_at = expiresAt.toISOString().slice(0, 10);
                    figmaSettingsForm.token_days_remaining = 90;
                }
            },
        });
}

function testFigmaConnection() {
    figmaTestForm.transform(() => ({
        team_id: figmaSettingsForm.team_id.trim(),
        token: figmaSettingsForm.token.trim() || null,
    })).post(route('settings.figma.test'), { preserveScroll: true });
}

function saveGitHubSettings() {
    githubSettingsForm.put(route('settings.github.update'), {
        preserveScroll: true,
        onSuccess: () => { githubSettingsForm.token = ''; },
    });
}

function testGitHubConnection() {
    githubTestForm.post(route('settings.github.test'), { preserveScroll: true });
}

function saveAirmailSettings() {
    airmailSettingsForm.put(route('settings.airmail.update'), {
        preserveScroll: true,
        onSuccess: () => { airmailSettingsForm.password = ''; },
    });
}

function testAirmailConnection() {
    airmailTestForm.post(route('settings.airmail.test'), { preserveScroll: true });
}


function runBackup() {
    router.post(route('settings.backup.run'), {}, { preserveScroll: true });
}

function openRestoreBackup(run) {
    if (!run?.restorable) return;

    restoreTarget.value = run;
    restoreConfirmText.value = '';
}

function cancelRestoreBackup() {
    restoreTarget.value = null;
    restoreConfirmText.value = '';
}

function confirmRestoreBackup() {
    if (!restoreTarget.value || restoreConfirmText.value !== 'RIPRISTINA') return;

    router.post(route('settings.backup.restore', restoreTarget.value.id), {}, {
        preserveScroll: true,
        onFinish: cancelRestoreBackup,
    });
}

function removeBackup(run) {
    remove(run, () => {
        router.delete(route('settings.backup.destroy', run.id), {
            preserveScroll: true,
            onFinish: cancelDelete,
        });
    });
}

function backupFrequencyLabel(frequency) {
    return {
        manual: 'Manuale',
        weekly: 'Settimanale',
        monthly: 'Mensile',
    }[frequency] || displayValue(frequency);
}

function backupStatusClass(status) {
    return {
        completed: 'bg-emerald-100 text-emerald-700',
        running: 'bg-sky-100 text-sky-700',
        failed: 'bg-red-100 text-red-700',
    }[status] || 'bg-gray-100 text-gray-700';
}

function backupStatusLabel(status) {
    return {
        completed: 'Completato',
        running: 'In corso',
        failed: 'Errore',
    }[status] || displayValue(status);
}

function fileSize(value) {
    const bytes = Number(value || 0);
    if (!bytes) return '-';
    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    const amount = bytes / (1024 ** index);

    return `${new Intl.NumberFormat('it-IT', { maximumFractionDigits: index ? 1 : 0 }).format(amount)} ${units[index]}`;
}

function remove(row, action = null) {
    if (!canDeleteRow(row)) return;
    if (isSuperadmin.value && !['users', 'tasks', 'calendar'].includes(props.section)) {
        executeDelete(row, action);
        return;
    }

    deleteTarget.value = row;
    deleteTargetAction.value = action;
    deleteConfirmText.value = '';
    archiveReason.value = '';
}

function canDeleteRow(row) {
    if (row?.google_event_id || row?.teamleader_meeting_id) return false;
    const permission = sectionPermission('delete');
    if (!permission || !hasPermission(permission)) return false;
    if (props.section === 'tasks' || props.section === 'calendar') {
        return !isEditor.value || row?.created_by === page.props.auth?.user?.id;
    }

    return true;
}

function deleteTargetName() {
    return deleteTarget.value?.name || deleteTarget.value?.title || deleteTarget.value?.number || deleteTarget.value?.email || deleteTarget.value?.client_name || deleteTarget.value?.user_name || deleteTarget.value?.storage_path || 'elemento';
}

function cancelDelete() {
    deleteTarget.value = null;
    deleteTargetAction.value = null;
    deleteConfirmText.value = '';
    archiveReason.value = '';
}

function confirmDelete() {
    if (props.section === 'users') {
        if (!deleteTarget.value || archiveReason.value.trim().length < 10) return;
        router.post(route('users.archive-requests.store', deleteTarget.value.id), { reason: archiveReason.value }, {
            preserveScroll: true,
            onFinish: cancelDelete,
        });
        return;
    }
    if (!deleteTarget.value || deleteConfirmText.value !== 'ELIMINA') return;
    executeDelete(deleteTarget.value, deleteTargetAction.value);
}

function reviewArchiveRequest() {
    if (!archiveReviewTarget.value) return;
    router.patch(route('users.archive-requests.review', archiveReviewTarget.value.id), {
        decision: archiveReviewDecision.value,
        note: archiveReviewNote.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            archiveReviewTarget.value = null;
            archiveReviewNote.value = '';
        },
    });
}

const auditDownloadUrl = computed(() => route('settings.logs.download', {
    from: auditFrom.value, to: auditTo.value, area: auditArea.value || undefined,
    user: auditUser.value || undefined, result: auditResult.value || undefined,
}));

function applyAuditFilters() {
    router.get(route('settings.index'), {
        tab: 'log', log_from: auditFrom.value, log_to: auditTo.value,
        log_area: auditArea.value, log_user: auditUser.value, log_result: auditResult.value,
    }, { preserveState: true, preserveScroll: true, only: ['auditLogs', 'auditFilters'] });
}

function executeDelete(row, action = null) {
    if (action) {
        action();
        return;
    }

    router.delete(route(`${routeBase.value}.destroy`, row.id), {
        data: props.section === 'tasks' ? { confirmation: deleteConfirmText.value } : {},
        preserveScroll: true,
        onFinish: cancelDelete,
    });
}

function showRoute(row) {
    if (!['clients', 'projects', 'tasks', 'users'].includes(props.section)) return null;
    return route(`${props.section}.show`, row.id);
}

function priorityClass(priority) {
    return {
        urgent: 'bg-red-100 text-red-700',
        high: 'bg-orange-100 text-orange-700',
        medium: 'bg-amber-100 text-amber-700',
        low: 'bg-emerald-100 text-emerald-700',
    }[priority] || 'bg-gray-100 text-gray-700';
}

function priorityColor(priority) {
    return {
        urgent: '#dc2626',
        high: '#f97316',
        medium: '#f59e0b',
        low: '#10b981',
    }[priority] || '#64748b';
}

function priorityTextColor(priority) {
    const hex = priorityColor(priority).replace('#', '');
    if (!/^[0-9a-f]{6}$/i.test(hex)) return '#ffffff';

    const [red, green, blue] = [0, 2, 4].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255);
    const luminance = [red, green, blue]
        .map((channel) => (channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4))
        .reduce((total, channel, index) => total + channel * [0.2126, 0.7152, 0.0722][index], 0);

    return luminance > 0.42 ? '#111827' : '#ffffff';
}

const subtaskIconPath = 'M20,15c-1.9,0-3.4,1.3-3.9,3H7c-2.8,0-5-2.2-5-5v-3h14.1c0.4,1.7,2,3,3.9,3c2.2,0,4-1.8,4-4s-1.8-4-4-4 c-1.9,0-3.4,1.3-3.9,3H2V3c0-0.6-0.4-1-1-1S0,2.4,0,3v10c0,3.9,3.1,7,7,7h9.1c0.4,1.7,2,3,3.9,3c2.2,0,4-1.8,4-4S22.2,15,20,15z M20,7c1.1,0,2,0.9,2,2s-0.9,2-2,2s-2-0.9-2-2S18.9,7,20,7z M20,21c-1.1,0-2-0.9-2-2s0.9-2,2-2s2,0.9,2,2S21.1,21,20,21z';


function activityText(activity) {
    return formatActivityText(activity, columnLabels);
}

function parseDateOnly(value) {
    if (!value) return null;
    const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);
    if (!year || !month || !day) return null;

    return new Date(year, month - 1, day);
}

function startOfWeek(value) {
    const date = new Date(value);
    date.setHours(0, 0, 0, 0);
    const day = date.getDay() || 7;
    date.setDate(date.getDate() - day + 1);

    return date;
}

function addTaskDays(value, days) {
    const date = new Date(value);
    date.setDate(date.getDate() + days);

    return date;
}

function changeTaskWeek(offset) {
    taskWeekStart.value = addTaskDays(taskWeekStart.value, offset * 7);
}

function resetTaskWeek() {
    taskWeekStart.value = startOfWeek(new Date());
}

const taskWeekEnd = computed(() => addTaskDays(taskWeekStart.value, 6));
const taskWeekLabel = computed(() => `${dateIt(taskWeekStart.value)} - ${dateIt(taskWeekEnd.value)}`);

function statusClass(status) {
    return {
        draft: 'bg-gray-100 text-gray-700',
        sent: 'bg-sky-100 text-sky-700',
        accepted: 'bg-indigo-100 text-indigo-700',
        rejected: 'bg-red-100 text-red-700',
        paid: 'bg-emerald-100 text-emerald-700',
        partially_paid: 'bg-amber-100 text-amber-700',
        overdue: 'bg-rose-100 text-rose-700',
        cancelled: 'bg-slate-100 text-slate-600',
    }[status] || 'bg-gray-100 text-gray-700';
}

const taskColumns = [
    ['todo', 'Da fare'],
    ['in_progress', 'In corso'],
    ['in_review', 'Review'],
    ['done', 'Fatte'],
];

const projectStatusLabels = {
    active: 'Attivo',
    completed: 'Completato',
    on_hold: 'In Pausa',
    archived: 'Archiviato',
};

function projectStatusClass(status) {
    return {
        active: 'bg-green-100 text-green-700',
        completed: 'bg-blue-100 text-blue-700',
        on_hold: 'bg-amber-100 text-amber-700',
        archived: 'bg-gray-100 text-gray-700',
    }[status] || 'bg-gray-100 text-gray-700';
}

const projectRows = computed(() => props.rows.filter((row) => {
    const search = projectSearch.value.trim().toLowerCase();
    const matchesText = matchesSearch([row.name, plainText(row.description), row.client_name], search);
    const matchesStatus = projectStatus.value === 'all' || row.status === projectStatus.value;
    const matchesUsers = !projectUserIds.value.length
        || projectUserIds.value.every((userId) => (row.follower_ids || []).includes(userId));

    return matchesText && matchesStatus && matchesUsers;
}));

const roleLabels = ROLE_LABELS;

const roleOrder = ['superadmin', 'admin', 'editor', 'guest'];
const absenceTypeLabels = {
    vacation: 'Ferie',
    permission: 'Permesso',
    sickness: 'Malattia',
    late: 'Ritardo',
    smart_working: 'Smart working',
    travel: 'Trasferta',
    recovery: 'Recupero',
    other: 'Altra assenza',
};
const absenceStatusLabels = {
    pending: 'In attesa',
    approved: 'Approvata',
    rejected: 'Rifiutata',
    needs_info: 'Integrazione richiesta',
};
const absenceStatusOptions = [
    { value: 'all', label: 'Tutte' },
    { value: 'pending', label: 'In attesa' },
    { value: 'approved', label: 'Approvate' },
    { value: 'rejected', label: 'Rifiutate' },
    { value: 'needs_info', label: 'Da integrare' },
    { value: 'revocation_pending', label: 'Revoche richieste' },
];
const absenceHourOptions = Array.from({ length: 14 }, (_, index) => {
    const hour = String(index + 7).padStart(2, '0');
    return { value: `${hour}:00`, label: `${hour}:00` };
});

function roleClass(role) {
    return {
        superadmin: 'bg-red-100 text-red-700',
        admin: 'bg-blue-100 text-blue-700',
        editor: 'bg-green-100 text-green-700',
        guest: 'bg-gray-100 text-gray-600',
    }[role] || 'bg-gray-100 text-gray-600';
}

function personAvatarClass(selected) {
    return [
        selected ? 'person-picker person-picker-selected' : 'person-picker',
        'group/person relative inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full transition duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300',
        selected
            ? 'bg-indigo-50 ring-2 ring-indigo-500 ring-offset-2 ring-offset-white'
            : 'bg-white/70 ring-1 ring-gray-200 hover:-translate-y-0.5 hover:ring-indigo-200 hover:shadow-[0_10px_24px_rgba(79,70,229,0.10)]',
    ];
}

function toggleProjectUserFilter(userId) {
    const current = [...projectUserIds.value];
    const index = current.indexOf(userId);
    if (index >= 0) {
        current.splice(index, 1);
    } else {
        current.push(userId);
    }
    projectUserIds.value = current;
}

function toggleProjectPeopleMenu() {
    const nextOpen = !projectPeopleMenuOpen.value;
    if (nextOpen) requestFloatingUiClose();
    projectPeopleMenuOpen.value = nextOpen;
}

function resetProjectFilters() {
    projectSearch.value = '';
    projectStatus.value = 'all';
    projectUserIds.value = [];
    projectPeopleMenuOpen.value = false;
}

function projectUsers(project) {
    const selected = project.follower_ids || [];
    return (props.users || []).filter((user) => selected.includes(user.id));
}

const selectedCalendarFilterUsers = computed(() => (props.users || []).filter((user) => calendarUserIds.value.includes(user.id)));

const calendarPeopleFilterLabel = computed(() => {
    if (calendarUnassignedOnly.value) return 'Non assegnate';
    if (!calendarUserIds.value.length) return 'Tutte le persone';
    if (calendarUserIds.value.length === 1) {
        const user = selectedCalendarFilterUsers.value[0];
        return user?.name || user?.email || '1 persona';
    }

    return `${calendarUserIds.value.length} persone`;
});

function toggleCalendarUserFilter(userId) {
    calendarUnassignedOnly.value = false;
    const current = [...calendarUserIds.value];
    const index = current.indexOf(userId);
    if (index >= 0) {
        current.splice(index, 1);
    } else {
        current.push(userId);
    }
    calendarUserIds.value = current;
}

function toggleCalendarPeopleMenu(event = null) {
    const nextOpen = !calendarPeopleMenuOpen.value;
    if (nextOpen) requestFloatingUiClose();
    calendarPeopleMenuStyle.value = dropdownMenuStyleFromEvent(event, 320);
    calendarPeopleMenuOpen.value = nextOpen;
}

function closeCalendarPeopleMenuOnOutside(event) {
    if (!calendarPeopleMenuOpen.value) return;
    if (calendarPeopleMenu.value?.contains(event.target)) return;
    if (event.target instanceof Element && event.target.closest('[data-calendar-people-menu]')) return;

    calendarPeopleMenuOpen.value = false;
}

const selectedProjectFilterUsers = computed(() => (props.users || []).filter((user) => projectUserIds.value.includes(user.id)));

const projectPeopleFilterLabel = computed(() => {
    if (!projectUserIds.value.length) return 'Tutte le persone';
    if (projectUserIds.value.length === 1) {
        const user = selectedProjectFilterUsers.value[0];
        return user?.name || user?.email || '1 persona';
    }

    return `${projectUserIds.value.length} persone`;
});

function closeProjectPeopleMenuOnOutside(event) {
    if (!projectPeopleMenuOpen.value) return;
    if (projectPeopleMenu.value?.contains(event.target)) return;

    projectPeopleMenuOpen.value = false;
}

const userRows = computed(() => props.rows.filter((row) => userRoleFilter.value === 'all' || (row.role || 'guest') === userRoleFilter.value));
const userRoleFilters = computed(() => [
    { value: 'all', label: 'Tutti', count: props.rows.length },
    ...roleOrder.map((role) => ({
        value: role,
        label: roleLabels[role],
        count: props.rows.filter((user) => (user.role || 'guest') === role).length,
    })),
]);
const usersByRole = computed(() => roleOrder
    .map((role) => ({ role, rows: userRows.value.filter((row) => (row.role || 'guest') === role) }))
    .filter((group) => group.rows.length));
const absenceRows = computed(() => props.rows);
const absenceTodayIso = computed(() => {
    const today = new Date();
    return formatCalendarDate(today.getFullYear(), today.getMonth(), today.getDate());
});
const absenceTodayRows = computed(() => (props.absenceTodayRequests || [])
    .filter((row) => !['smart_working', 'travel'].includes(row.type) && isAbsenceActiveOn(row, absenceTodayIso.value))
    .sort((a, b) => {
        const timeCompare = String(a.start_time || '').localeCompare(String(b.start_time || ''));
        if (timeCompare) return timeCompare;

        return String(a.user_name || '').localeCompare(String(b.user_name || ''));
    }));
const smartworkingDayKeys = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
const smartworkingTodayKey = computed(() => smartworkingDayKeys[new Date().getDay()]);
const smartworkingTodayRows = computed(() => (props.attendanceTeamUsers || [])
    .filter(user => !(props.absenceTodayRequests || []).some(row => row.closure && row.user_id === user.id))
    .filter((user) => user.smartworking_day === smartworkingTodayKey.value || (props.absenceTodayRequests || []).some((row) => row.user_id === user.id && row.type === 'smart_working' && isAbsenceActiveOn(row, absenceTodayIso.value)))
    .sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''))));

function absenceUser(row) {
    return {
        id: row.user_id,
        name: row.user_name,
        email: row.user_email,
        avatar_url: row.user_avatar_url,
    };
}

function isAbsenceActiveOn(row, day) {
    const start = String(row.start_date || '').slice(0, 10);
    const end = String(row.end_date || row.start_date || '').slice(0, 10);

    return start && day >= start && day <= end;
}

function absenceExtraInfo(row) {
    if (row.closure) return 'Chiusura aziendale';
    if (['permission', 'late'].includes(row.type) && (row.start_time || row.end_time)) {
        return `${String(row.start_time || '--:--').slice(0, 5)} - ${String(row.end_time || '--:--').slice(0, 5)}`;
    }

    if (row.type === 'sickness' && row.inps_code) {
        return `INPS ${row.inps_code}`;
    }

    return '';
}

function smartworkingUserLabel(user) {
    return user.job_title || user.email || '';
}

function absenceStatusClass(status) {
    return {
        pending: 'bg-amber-50 text-amber-700',
        approved: 'bg-emerald-50 text-emerald-700',
        rejected: 'bg-red-50 text-red-700',
    }[status] || 'bg-gray-100 text-gray-600';
}

function absenceNeedsEndDate(type) {
    return ['vacation', 'sickness', 'other', 'smart_working', 'travel', 'recovery'].includes(type);
}

function absenceNeedsTime(type) {
    return ['permission', 'late', 'other'].includes(type);
}

function ensureAbsenceDraft(row) {
    if (absenceDrafts.value[row.id]) return absenceDrafts.value[row.id];

    absenceDrafts.value = {
        ...absenceDrafts.value,
        [row.id]: {
            type: row.type || 'vacation',
            start_date: row.start_date || '',
            end_date: row.end_date || row.start_date || '',
            start_time: row.start_time ? String(row.start_time).slice(0, 5) : '',
            end_time: row.end_time ? String(row.end_time).slice(0, 5) : '',
            inps_code: row.inps_code || '',
            status: row.status || 'pending',
            notes: row.notes || '',
        },
    };

    return absenceDrafts.value[row.id];
}

function absencePayload(row) {
    const draft = ensureAbsenceDraft(row);
    const type = draft.type || 'vacation';

    return {
        type,
        start_date: draft.start_date || row.start_date,
        end_date: absenceNeedsEndDate(type) ? (draft.end_date || draft.start_date || row.start_date) : (draft.start_date || row.start_date),
        start_time: absenceNeedsTime(type) ? (draft.start_time || null) : null,
        end_time: absenceNeedsTime(type) ? (draft.end_time || null) : null,
        inps_code: type === 'sickness' ? (draft.inps_code || null) : null,
        status: draft.status || 'pending',
        notes: draft.notes || null,
    };
}

function saveAbsenceInline(row, delay = AUTOSAVE_IDLE_DELAY) {
    window.clearTimeout(absenceAutosaveTimers[row.id]);
    absenceAutosaveTimers[row.id] = window.setTimeout(() => {
        router.put(route('absences.update', row.id), absencePayload(row), {
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
        });
    }, autosaveDelay(delay));
}

function updateAbsenceStatus(row, status) {
    ensureAbsenceDraft(row).status = status;
    router.patch(route('absences.status.update', row.id), { status }, {
        preserveScroll: true,
        preserveState: true,
    });
}
function canApproveAbsence(row) {
    return row.status === 'pending' && (isSuperadmin.value || props.attendanceSettings?.approvers?.[row.type] === 'admin');
}

const isUpdatesSection = computed(() => props.section?.startsWith('updates-'));
const showUpdateReport = computed(() => props.serviceName === 'ADV');
const showUpdateNewsletter = computed(() => props.serviceName === 'NEWSLETTER');
const updateRows = computed(() => props.rows || []);
const cadenceLabels = {
    on_request: 'Su richiesta',
    weekly: 'Settimanale',
    biweekly: 'Bisettimanale',
    monthly: 'Mensile',
};

function openServiceUpdate(row) {
    if (row.id) {
        editRow(row);
        return;
    }

    openCreate({
        client_id: row.client_id,
        responsible_user_id: row.responsible_user_id || '',
        cadence: row.cadence || '',
        contact: row.contact || '',
        report_url: row.report_url || '',
        notes: row.notes || '',
    });
}

function updateRowKey(row) {
    return row.id || row.client_id;
}

function syncUpdateDrafts(rows = updateRows.value) {
    const next = {};
    rows.forEach((row) => {
        next[updateRowKey(row)] = {
            notes: row.notes || '',
            report_url: row.report_url || '',
            cadence: row.cadence || '',
            contact: row.contact || '',
            responsible_user_id: row.responsible_user_id || '',
        };
    });
    updateDrafts.value = next;
}

watch(updateRows, (rows) => syncUpdateDrafts(rows), { immediate: true });

function draftValue(row, field) {
    return updateDrafts.value[updateRowKey(row)]?.[field] ?? '';
}

function setDraftValue(row, field, value) {
    const key = updateRowKey(row);
    updateDrafts.value = {
        ...updateDrafts.value,
        [key]: {
            ...(updateDrafts.value[key] || {}),
            [field]: value,
        },
    };
}

function saveServiceUpdateInline(row, patch = {}) {
    const key = updateRowKey(row);
    const draft = updateDrafts.value[key] || {};
    const payload = {
        client_id: row.client_id,
        responsible_user_id: draft.responsible_user_id || null,
        cadence: draft.cadence || null,
        contact: draft.contact || null,
        report_url: draft.report_url || null,
        notes: draft.notes || null,
        ...patch,
    };

    savingUpdateKeys.value = [...new Set([...savingUpdateKeys.value, key])];

    const options = {
        preserveScroll: true,
        only: ['rows', 'errors', 'flash'],
        onFinish: () => {
            savingUpdateKeys.value = savingUpdateKeys.value.filter((item) => item !== key);
        },
    };

    if (row.id) {
        router.put(route(`${routeBase.value}.update`, row.id), payload, options);
        return;
    }

    router.post(route(`${routeBase.value}.store`), payload, options);
}

function saveDraftField(row, field) {
    const value = draftValue(row, field);
    const current = row[field] || '';
    if ((value || '') === (current || '')) return;
    saveServiceUpdateInline(row, { [field]: value || null });
}

const taskLiveRows = ref(null);
const taskRows = computed(() => (taskLiveRows.value ?? props.rows).filter((row) => {
    if (row.parent_task_id !== null && row.parent_task_id !== undefined && row.parent_task_id !== '') return false;

    const dueDate = parseDateOnly(row.due_date);
    const startDate = parseDateOnly(row.start_date) || dueDate;
    const matchesWeek = dueDate && startDate <= taskWeekEnd.value && dueDate >= taskWeekStart.value;
    const search = taskSearch.value.trim().toLowerCase();
    const matchesPeriod = taskPeriod.value === 'all' || Boolean(search) || matchesWeek;
    const matchesText = matchesSearch([row.title, row.client_name, row.project_name, row.service_name], search);
    const matchesStatus = taskStatus.value === 'all' || row.status === taskStatus.value;
    const matchesPriority = taskPriority.value === 'all' || row.priority === taskPriority.value;
    const matchesType = taskType.value === 'all' || (row.task_type || 'task') === taskType.value;

    const matchesUser = taskUnassignedOnly.value
        ? !(row.assignee_ids || []).length
        : !taskUserIds.value.length || (row.assignee_ids || []).some((id) => taskUserIds.value.includes(id));
    return matchesPeriod && matchesText && matchesStatus && matchesPriority && matchesType && matchesUser;
}));

function tasksByStatus(status) {
    return taskRows.value
        .filter((row) => row.status === status)
        .sort((first, second) => {
            const firstDate = first.due_date || '9999-12-31';
            const secondDate = second.due_date || '9999-12-31';
            return firstDate.localeCompare(secondDate)
                || String(first.due_time || '').localeCompare(String(second.due_time || ''))
                || String(first.title || '').localeCompare(String(second.title || ''), 'it', { sensitivity: 'base' });
        });
}

const clientRows = ref(props.section === 'clients' ? [...props.rows] : []);
const clientPaging = ref(props.clientPagination || { page: 1, hasMore: false, total: 0 });
const clientLoading = ref(false);
const clientLoadError = ref('');
const clientSentinel = ref(null);
let clientObserver;
let clientController;
let clientTimer;
let clientGeneration = 0;

async function loadClientPage(reset = false) {
    if (props.section !== 'clients' || (!reset && (clientLoading.value || !clientPaging.value.hasMore))) return;
    clientController?.abort();
    const controller = new AbortController();
    clientController = controller;
    const generation = ++clientGeneration;
    clientLoading.value = true;
    clientLoadError.value = '';
    try {
        const params = new URLSearchParams({
            client_page: '1', page: String(reset ? 1 : clientPaging.value.page + 1),
            search: clientSearch.value.trim(), service: clientService.value, sort: clientSort.value,
        });
        const response = await fetch(route(props.clientArchive ? 'clients.archive' : 'clients.index') + '?' + params, {
            headers: { Accept: 'application/json' }, signal: controller.signal,
        });
        if (!response.ok) throw new Error('request');
        const data = await response.json();
        if (generation !== clientGeneration) return;
        clientRows.value = reset ? data.rows : [...new Map([...clientRows.value, ...data.rows].map(row => [row.id, row])).values()];
        clientPaging.value = data.pagination;
    } catch (error) {
        if (error.name !== 'AbortError' && generation === clientGeneration) clientLoadError.value = 'Caricamento non riuscito. Riprova.';
    } finally {
        if (generation === clientGeneration) clientLoading.value = false;
    }
}
watch([clientSearch, clientService, clientSort, () => props.clientArchive], () => {
    if (props.section !== 'clients') return;
    clearTimeout(clientTimer);
    clientController?.abort();
    clientGeneration++;
    clientRows.value = [];
    clientPaging.value = { page: 0, hasMore: true, total: 0 };
    clientLoading.value = true;
    clientTimer = setTimeout(() => loadClientPage(true), 250);
});
watch(() => props.rows, () => {
    if (props.section !== 'clients') return;
    if (clientSearch.value || clientService.value !== 'all' || clientSort.value !== 'name_asc') { loadClientPage(true); return; }
    clientRows.value = [...props.rows];
    clientPaging.value = props.clientPagination || { page: 1, hasMore: false, total: props.rows.length };
});
watch(clientSentinel, (element) => {
    clientObserver?.disconnect();
    if (!element) return;
    clientObserver = new IntersectionObserver(entries => {
        if (entries.some(entry => entry.isIntersecting)) loadClientPage();
    }, { rootMargin: '250px' });
    clientObserver.observe(element);
}, { flush: 'post' });
onUnmounted(() => {
    clientObserver?.disconnect();
    clientController?.abort();
    clearTimeout(clientTimer);
});

const clientServicesDrag = {
    element: null,
    pointerId: null,
    startX: 0,
    scrollLeft: 0,
    dragged: false,
};
const clientServicesAutoScroll = {
    element: null,
    frame: null,
    lastTime: 0,
    loopPoint: 0,
};

function stopClientServicesAutoScroll() {
    if (clientServicesAutoScroll.frame) {
        window.cancelAnimationFrame(clientServicesAutoScroll.frame);
    }
    clientServicesAutoScroll.element?.classList.remove('is-looping');
    clientServicesAutoScroll.element = null;
    clientServicesAutoScroll.frame = null;
    clientServicesAutoScroll.lastTime = 0;
    clientServicesAutoScroll.loopPoint = 0;
}

function animateClientServices(time) {
    const state = clientServicesAutoScroll;
    if (!state.element) return;

    if (!state.lastTime) state.lastTime = time;
    if (clientServicesDrag.element !== state.element) {
        state.element.scrollLeft += ((time - state.lastTime) / 1000) * 22;
        if (state.element.scrollLeft >= state.loopPoint) {
            state.element.scrollLeft -= state.loopPoint;
        }
    }
    state.lastTime = time;
    state.frame = window.requestAnimationFrame(animateClientServices);
}

function startClientServicesAutoScroll(event) {
    const element = event.currentTarget.querySelector('.client-services-carousel');
    const repeatedStart = element?.querySelector('[data-services-loop-copy]');
    const firstService = element?.querySelector('[data-services-original]');
    if (!element || !repeatedStart || !firstService) return;

    const loopPoint = repeatedStart.offsetLeft - firstService.offsetLeft;
    if (loopPoint <= element.clientWidth) return;

    stopClientServicesAutoScroll();
    clientServicesAutoScroll.element = element;
    clientServicesAutoScroll.loopPoint = loopPoint;
    element.classList.add('has-loop-copy', 'is-looping');
    clientServicesAutoScroll.frame = window.requestAnimationFrame(animateClientServices);
}

function canScrollClientServices(element) {
    return element && element.scrollWidth > element.clientWidth;
}

function startClientServicesDrag(event) {
    const element = event.currentTarget;
    if (!canScrollClientServices(element)) return;

    event.preventDefault();
    clientServicesDrag.element = element;
    clientServicesDrag.pointerId = event.pointerId;
    clientServicesDrag.startX = event.clientX;
    clientServicesDrag.scrollLeft = element.scrollLeft;
    clientServicesDrag.dragged = false;
    element.classList.add('is-dragging');
    document.addEventListener('pointermove', dragClientServices, { passive: false });
    document.addEventListener('pointerup', stopClientServicesDrag);
    document.addEventListener('pointercancel', stopClientServicesDrag);
}

function dragClientServices(event) {
    const element = clientServicesDrag.element;
    if (!element || clientServicesDrag.pointerId !== event.pointerId) return;

    const delta = event.clientX - clientServicesDrag.startX;
    if (Math.abs(delta) > 3) {
        clientServicesDrag.dragged = true;
    }

    event.preventDefault();
    element.scrollLeft = clientServicesDrag.scrollLeft - delta;
}

function stopClientServicesDrag(event) {
    const element = clientServicesDrag.element;
    if (!element || (event.pointerId && clientServicesDrag.pointerId !== event.pointerId)) return;

    element.classList.remove('is-dragging');
    document.removeEventListener('pointermove', dragClientServices);
    document.removeEventListener('pointerup', stopClientServicesDrag);
    document.removeEventListener('pointercancel', stopClientServicesDrag);
    clientServicesDrag.element = null;
    clientServicesDrag.pointerId = null;

    const repeatedStart = element.querySelector('[data-services-loop-copy]');
    const firstService = element.querySelector('[data-services-original]');
    const loopPoint = repeatedStart && firstService
        ? repeatedStart.offsetLeft - firstService.offsetLeft
        : 0;
    if (loopPoint && element.scrollLeft >= loopPoint) {
        element.scrollLeft -= loopPoint;
    }
}

function cancelClientServicesDrag() {
    const element = clientServicesDrag.element;
    element?.classList.remove('is-dragging');
    document.removeEventListener('pointermove', dragClientServices);
    document.removeEventListener('pointerup', stopClientServicesDrag);
    document.removeEventListener('pointercancel', stopClientServicesDrag);
    clientServicesDrag.element = null;
    clientServicesDrag.pointerId = null;
    clientServicesDrag.dragged = false;
}

function scrollClientServicesWheel(event) {
    const element = event.currentTarget;
    if (!canScrollClientServices(element)) return;

    event.preventDefault();
    element.scrollLeft += event.deltaX || event.deltaY;
}

function blockClientServicesClick(event) {
    event.preventDefault();
    event.stopPropagation();
    clientServicesDrag.dragged = false;
}

const monthNames = ['Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'];
const dayNames = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
const calendarYear = computed(() => currentCalendarDate.value.getFullYear());
const calendarMonth = computed(() => currentCalendarDate.value.getMonth());
const attendanceCalendarEvents = ref(props.attendanceEvents || []);
const calendarHolidays = ref(props.calendarHolidays || {});
const attendanceCalendarByDay = computed(() => {
    const result = {};
    for (const event of attendanceCalendarEvents.value) {
        (result[event.date] ||= []).push(event);
    }
    return result;
});
const attendanceEventMeta = {
    vacation: ['Ferie', 'bg-emerald-50 text-emerald-700'],
    permission: ['Permesso', 'bg-amber-50 text-amber-700'],
    sickness: ['Non disponibile', 'bg-rose-50 text-rose-700'],
    late: ['Ritardo', 'bg-orange-50 text-orange-700'],
    smart_working: ['Smart', 'bg-sky-50 text-sky-700'],
    travel: ['Trasferta', 'bg-violet-50 text-violet-700'],
    recovery: ['Recupero', 'bg-teal-50 text-teal-700'],
    other: ['Non disponibile', 'bg-gray-100 text-gray-700'],
};
function attendanceEventLabel(event) {
    if (event.closure) return 'Ferie · Chiusura aziendale';
    return event.type === 'sickness' && isSuperadmin.value ? 'Malattia' : (attendanceEventMeta[event.type]?.[0] || 'Non disponibile');
}
function calendarAttendanceForDay(date) {
    if (calendarHolidays.value[date]) return [];
    if (calendarUnassignedOnly.value) return [];
    return (attendanceCalendarByDay.value[date] || []).filter((event) => event.type !== 'presence_summary' && (!calendarUserIds.value.length || calendarUserIds.value.includes(event.user_id)));
}
function calendarPresenceForDay(date) {
    return (attendanceCalendarByDay.value[date] || []).find((event) => event.type === 'presence_summary');
}
function calendarPreviewAssignees(task) {
    const assigneeIds = task.assignee_ids || [];
    return (props.users || []).filter((user) => assigneeIds.includes(user.id));
}
let attendanceRequestNumber = 0;
async function loadCalendarAttendance() {
    if (props.section !== 'calendar') return;
    const first = new Date(calendarYear.value, calendarMonth.value - 1, 1);
    const last = new Date(calendarYear.value, calendarMonth.value + 2, 6);
    const from = formatCalendarDate(first.getFullYear(), first.getMonth(), first.getDate());
    const to = formatCalendarDate(last.getFullYear(), last.getMonth(), last.getDate());
    const number = ++attendanceRequestNumber;
    try {
        const response = await fetch(route('calendar.attendance', { from, to }), { credentials: 'same-origin' });
        if (!response.ok) return;
        const data = await response.json();
        if (number === attendanceRequestNumber) {
            attendanceCalendarEvents.value = data.events || [];
            calendarHolidays.value = data.holidays || {};
        }
    } catch { /* Keep the currently visible data if offline. */ }
}
watch(() => `${calendarYear.value}-${calendarMonth.value}`, loadCalendarAttendance);
const calendarMonthSections = computed(() => [-1, 0, 1].map((delta) => {
    const date = new Date(calendarYear.value, calendarMonth.value + delta, 1);
    const year = date.getFullYear();
    const month = date.getMonth();

    return {
        key: `${year}-${month}`,
        delta,
        year,
        month,
        label: `${monthNames[month]} ${year}`,
        cells: buildCalendarGrid(year, month, delta > -1),
    };
}));

function buildCalendarGrid(year, month, continuesPreviousMonth = false) {
    const days = new Date(year, month + 1, 0).getDate();
    const offset = (new Date(year, month, 1).getDay() + 6) % 7;
    const cells = [];
    for (let index = 0; !continuesPreviousMonth && index < offset; index += 1) {
        cells.push({ key: `empty-${index}`, empty: true });
    }
    const trailingDays = (7 - ((offset + days) % 7)) % 7;
    // The previous section already contains this month's opening partial week.
    const firstDay = continuesPreviousMonth && offset > 0 ? 8 - offset : 1;
    for (let day = firstDay; day <= days + trailingDays; day += 1) {
        const cellDate = new Date(year, month, day);
        const date = formatCalendarDate(cellDate.getFullYear(), cellDate.getMonth(), cellDate.getDate());
        const weekday = (cellDate.getDay() + 6) % 7;
        cells.push({
            key: date,
            day: cellDate.getDate(),
            outsideMonth: day > days,
            monthLabel: monthNames[cellDate.getMonth()].slice(0, 3),
            date,
            weekday,
            weekend: weekday >= 5,
            today: isCalendarToday(cellDate.getFullYear(), cellDate.getMonth(), cellDate.getDate()),
            tasks: tasksForDay(date),
        });
    }
    cells.forEach((cell, index) => {
        cell.weekIndex = Math.floor(index / 7);
    });
    for (let week = 0; week < Math.ceil(cells.length / 7); week += 1) {
        const weekCells = cells.filter((cell) => !cell.empty && cell.weekIndex === week);
        const spanningTasks = [...new Map(weekCells.flatMap((cell) => cell.tasks)
            .filter(isMultiDayTask).map((task) => [task.id, task])).values()]
            .sort((a, b) => taskDateRange(a).start.localeCompare(taskDateRange(b).start)
                || taskDateRange(a).end.localeCompare(taskDateRange(b).end)
                || String(a.id).localeCompare(String(b.id)));
        const laneEnds = [];
        const taskLanes = new Map();
        for (const task of spanningTasks) {
            const { start, end } = taskDateRange(task);
            let lane = laneEnds.findIndex((lastEnd) => lastEnd < start);
            if (lane === -1) lane = laneEnds.length;
            laneEnds[lane] = end;
            taskLanes.set(task.id, lane);
        }
        for (const cell of weekCells) {
            const activeSpans = cell.tasks.filter(isMultiDayTask);
            const highestLane = Math.max(-1, ...activeSpans.map((task) => taskLanes.get(task.id)));
            const slots = Array.from({ length: highestLane + 1 }, (_, lane) =>
                activeSpans.find((task) => taskLanes.get(task.id) === lane)
                || { id: `empty-lane-${cell.date}-${lane}`, placeholder: true });
            cell.taskSlots = [...slots, ...cell.tasks.filter((task) => !isMultiDayTask(task))];
            cell.spanningSlotCount = slots.length;
        }
    }
    return cells;
}

function formatCalendarDate(year, month, day) {
    return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function isCalendarToday(year, month, day) {
    const today = new Date();
    return today.getFullYear() === year && today.getMonth() === month && today.getDate() === day;
}

function changeMonth(delta) {
    calendarCreateDate.value = null;
    expandedCalendarDays.value = [];
    currentCalendarDate.value = new Date(calendarYear.value, calendarMonth.value + delta, 1);
    centerCalendarScroll();
}

function centerCalendarScroll() {
    nextTick(() => {
        const element = calendarScrollArea.value;
        if (!element) return;

        calendarScrollResetting = true;
        const currentMonth = element.querySelector('[data-current-calendar-month="true"]');
        const today = new Date();
        const showingCurrentMonth = calendarYear.value === today.getFullYear() && calendarMonth.value === today.getMonth();
        const todayCell = showingCurrentMonth
            ? element.querySelector(`[data-calendar-date="${formatCalendarDate(today.getFullYear(), today.getMonth(), today.getDate())}"]`)
            : null;
        const firstMonthDay = element.querySelector(`[data-calendar-date="${formatCalendarDate(calendarYear.value, calendarMonth.value, 1)}"]`);
        const target = todayCell || firstMonthDay || currentMonth;
        element.scrollTop = target
            ? target.getBoundingClientRect().top - element.getBoundingClientRect().top + element.scrollTop
            : element.scrollHeight / 3;
        window.clearTimeout(calendarScrollTimer);
        calendarScrollTimer = window.setTimeout(() => {
            calendarScrollResetting = false;
        }, 140);
    });
}

function handleCalendarScroll(event) {
    if (calendarScrollResetting) return;
    const element = event.currentTarget;
    const threshold = 140;

    if (element.scrollTop < threshold) {
        changeMonth(-1);
        return;
    }

    if (element.scrollTop + element.clientHeight > element.scrollHeight - threshold) {
        changeMonth(1);
    }
}

function taskTypeLabel(type) {
    return {
        task: 'Task',
        project: 'Task',
        ongoing: 'Continuativa',
        meeting: 'Meeting',
    }[type || 'task'] || type;
}

function calendarTaskTypeButtonClass(type) {
    const active = calendarTaskForm.task_type === type || (type === 'project' && calendarTaskForm.task_type === 'task');
    const styles = {
        project: active
            ? 'border-indigo-500 bg-indigo-50 text-indigo-700 shadow-sm'
            : 'border-indigo-200 bg-white text-indigo-700 hover:bg-indigo-50',
        ongoing: active
            ? 'border-amber-500 bg-amber-50 text-amber-800 shadow-sm'
            : 'border-amber-200 bg-white text-amber-700 hover:bg-amber-50',
        meeting: active
            ? 'border-violet-500 bg-violet-50 text-violet-800 shadow-sm'
            : 'border-violet-200 bg-white text-violet-700 hover:bg-violet-50',
    };

    return styles[type] || styles.project;
}

function openCalendarTask(task, options = {}) {
    const normalizedTask = normalizeCalendarTask(task);
    if (!options.preserveStack) {
        calendarTaskParentStack.value = [];
    }
    calendarShowAllComments.value = false;
    calendarShowAllActivity.value = false;
    calendarTaskActionMenuOpen.value = false;
    calendarTaskPanel.value = normalizedTask;
    calendarTaskPanelMode.value = 'edit';
    calendarTaskPanelClosedByUser.value = false;
    calendarTaskPanelOpen.value = true;
    calendarTaskAutosaveState.value = 'idle';
    calendarTaskAutosaveError.value = '';
    window.clearTimeout(calendarTaskAutosaveTimer);
    calendarTaskForm.defaults({
        id: normalizedTask.id,
        title: normalizedTask.title || '',
        description: normalizedTask.description || '',
        project_id: normalizedTask.project_id || '',
        client_id: normalizedTask.client_id || '',
        service_id: normalizedTask.service_id || '',
        task_type: normalizedTask.task_type || 'project',
        status: normalizedTask.status || 'todo',
        priority: normalizedTask.priority || 'medium',
        start_date: normalizedTask.start_date || '',
        due_date: normalizedTask.due_date || '',
        due_time: normalizedTask.due_time ? String(normalizedTask.due_time).slice(0, 5) : '',
        location: normalizedTask.location || '',
        recurring_enabled: Boolean(normalizedTask.recurring_enabled),
        recurring_interval_value: normalizedTask.recurring_interval_value || 1,
        recurring_interval_unit: normalizedTask.recurring_interval_unit || 'week',
        recurring_mode: normalizedTask.recurring_mode || 'fixed',
        recurring_weekday: normalizedTask.recurring_weekday || 1,
        recurring_month_day: normalizedTask.recurring_month_day || 1,
        assignee_ids: [...(normalizedTask.assignee_ids || [])],
        follower_ids: [...(normalizedTask.follower_ids || [])],
        dependency_ids: (normalizedTask.dependencies || []).map((dependency) => dependency.id),
        dependent_ids: (normalizedTask.dependents || []).map((dependent) => dependent.id),
    });
    calendarTaskForm.reset();
    calendarTaskForm.clearErrors();
    hydrateCalendarTaskRelated(normalizedTask);
    refreshCalendarTaskDescriptionEditor();
}

const calendarLiveRows = ref(null);
const calendarRealtimeState = useCalendarRealtime(
    props,
    () => Boolean(calendarDraggedTask.value) || ['queued', 'saving'].includes(calendarTaskAutosaveState.value),
    (rows) => {
        if (props.section === 'tasks') {
            taskLiveRows.value = rows;
            return;
        }
        calendarLiveRows.value = rows;
        calendarRowOverrides.value = {};
    },
);

function calendarRowsWithOverrides(rows = calendarLiveRows.value ?? props.rows) {
    return (rows || []).map((row) => {
        const override = calendarRowOverrides.value[row.id];

        return override ? normalizeCalendarTask({ ...row, ...override }) : row;
    });
}

function rememberCalendarRowOverride(task) {
    if (!task?.id || task.parent_task_id) return;

    calendarRowOverrides.value = {
        ...calendarRowOverrides.value,
        [task.id]: normalizeCalendarTask(task),
    };
}

function findCalendarTaskInRows(taskId, rows = calendarRowsWithOverrides()) {
    if (!taskId) return null;

    for (const row of rows || []) {
        if (row.id === taskId) return normalizeCalendarTask(row);

        const subtask = (row.subtasks || []).find((item) => item.id === taskId);
        if (subtask) {
            return normalizeCalendarTask({
                ...subtask,
                parent_task_id: subtask.parent_task_id || row.id,
                parent_title: row.title,
            });
        }
    }

    return null;
}

function refreshCalendarTaskPanelFromRows(rows = calendarRowsWithOverrides()) {
    if (!calendarTaskPanelOpen.value || !calendarTaskForm.id) return;

    const freshTask = findCalendarTaskInRows(calendarTaskForm.id, rows);
    if (!freshTask) return;

    calendarTaskPanel.value = normalizeCalendarTask(freshTask);
    hydrateCalendarTaskRelated(calendarTaskPanel.value);
}

async function refreshCalendarTaskPanelFromServer(taskId = calendarTaskPanel.value?.id || calendarTaskForm.id) {
    if (!taskId) return;

    const response = await fetch(route('tasks.snapshot', taskId), {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) return;

    const freshTask = normalizeCalendarTask(await response.json());
    rememberCalendarRowOverride(freshTask);
    openCalendarTask(freshTask, { preserveStack: true });
    return freshTask;
}

function openCalendarTaskCreate(type, date) {
    if (date && calendarHolidays.value[date]) return;
    const taskType = type === 'task' ? 'project' : type;
    calendarCreateDate.value = null;
    calendarTaskParentStack.value = [];
    calendarShowAllComments.value = false;
    calendarShowAllActivity.value = false;
    calendarTaskActionMenuOpen.value = false;
    calendarTaskPanelMode.value = 'create';
    calendarTaskPanelClosedByUser.value = false;
    calendarTaskPanel.value = {
        id: '',
        title: '',
        description: '',
        project_id: '',
        client_id: '',
        service_id: '',
        task_type: taskType,
        status: 'todo',
        priority: 'medium',
        start_date: '',
        due_date: date || '',
        due_time: taskType === 'meeting' ? '09:00' : '',
        location: '',
        recurring_enabled: false,
        recurring_interval_value: 1,
        recurring_interval_unit: 'week',
        recurring_mode: 'fixed',
        recurring_weekday: 1,
        recurring_month_day: 1,
        assignee_ids: page.props.auth?.user?.id ? [page.props.auth.user.id] : [],
        follower_ids: [],
        dependency_ids: [],
        dependent_ids: [],
        dependencies: [],
        dependents: [],
        blocked_dependencies_count: 0,
        subtasks: [],
        comments: [],
        activity: [],
    };
    calendarTaskPanelOpen.value = true;
    calendarTaskAutosaveState.value = 'idle';
    calendarTaskAutosaveError.value = '';
    window.clearTimeout(calendarTaskAutosaveTimer);
    calendarTaskForm.defaults({ ...calendarTaskPanel.value });
    calendarTaskForm.reset();
    calendarTaskForm.clearErrors();
    hydrateCalendarTaskRelated(calendarTaskPanel.value);
    calendarCommentForm.reset();
    calendarSubtaskForm.reset();
    refreshCalendarTaskDescriptionEditor();
    refreshCalendarCommentEditor('new');
}

function closeCalendarTaskPanel() {
    if (calendarTaskAutosaveState.value === 'queued') saveCalendarTaskInline(0);
    calendarTaskPanelClosedByUser.value = true;
    calendarTaskPanelOpen.value = false;
    calendarTaskPanel.value = null;
    calendarTaskParentStack.value = [];
    calendarTaskPanelMode.value = 'edit';
    calendarEditingCommentId.value = null;
    calendarTaskFeedTab.value = 'comments';
    calendarShowAllComments.value = false;
    calendarShowAllActivity.value = false;
    calendarTaskActionMenuOpen.value = false;
    calendarDependencyToAdd.value = '';
    calendarTaskAutosaveState.value = 'idle';
    calendarTaskAutosaveError.value = '';
    window.clearTimeout(calendarTaskAutosaveTimer);
}

function openCalendarSubtask(subtask) {
    const parent = calendarTaskPanel.value;
    if (!parent) return;

    calendarTaskParentStack.value = [...calendarTaskParentStack.value, parent];
    openCalendarTask({
        ...subtask,
        task_type: subtask.task_type || 'task',
        subtasks: filteredCalendarSubtasks(subtask),
        comments: subtask.comments || [],
        activity: subtask.activity || [],
        assignee_ids: subtask.assignee_ids || [],
        follower_ids: subtask.follower_ids || [],
        dependency_ids: (subtask.dependencies || []).map((dependency) => dependency.id),
        dependent_ids: (subtask.dependents || []).map((dependent) => dependent.id),
        parent_task_id: parent.id,
        parent_title: parent.title,
    }, { preserveStack: true });
    scrollCalendarTaskDrawerTop();
}

function returnToCalendarParentTask() {
    const stack = [...calendarTaskParentStack.value];
    const parent = stack.pop();
    if (!parent) return;

    calendarTaskParentStack.value = stack;
    openCalendarTask(parent, { preserveStack: true });
    scrollCalendarTaskDrawerTop();
}

function scrollCalendarTaskDrawerTop() {
    nextTick(() => {
        calendarTaskDrawerBody.value?.scrollTo?.({ top: 0, behavior: 'smooth' });
    });
}

function hydrateCalendarTaskRelated(task) {
    const subtasks = filteredCalendarSubtasks(task);
    const comments = task?.comments || [];
    const nextSubtasks = {};
    const nextComments = {};

    for (const subtask of subtasks) {
        nextSubtasks[subtask.id] = {
            ...(calendarSubtaskDrafts.value[subtask.id] || {}),
            title: subtask.title || '',
            task_type: subtask.task_type || 'task',
            status: subtask.status || 'todo',
            priority: subtask.priority || 'medium',
            project_id: subtask.project_id || task?.project_id || '',
            client_id: subtask.client_id || task?.client_id || '',
            service_id: subtask.service_id || task?.service_id || '',
            start_date: subtask.start_date || '',
            due_date: subtask.due_date || '',
            due_time: subtask.due_time ? String(subtask.due_time).slice(0, 5) : '',
            location: subtask.location || '',
            description: subtask.description || '',
            assignee_ids: [...(subtask.assignee_ids || [])],
            follower_ids: [...(subtask.follower_ids || [])],
        };
    }

    for (const comment of comments) {
        nextComments[comment.id] = {
            ...(calendarCommentDrafts.value[comment.id] || {}),
            content: comment.content || '',
        };
    }

    calendarSubtaskDrafts.value = nextSubtasks;
    calendarCommentDrafts.value = nextComments;
}

function calendarPanelSubtasks() {
    return filteredCalendarSubtasks(calendarTaskPanel.value);
}

function filteredCalendarSubtasks(task) {
    if (!task?.id) return [];

    return (task.subtasks || [])
        .filter((subtask) => !subtask.parent_task_id || subtask.parent_task_id === task.id)
        .map((subtask) => normalizeCalendarTask({
            ...subtask,
            parent_task_id: subtask.parent_task_id || task.id,
            parent_title: subtask.parent_title || task.title,
        }));
}

function normalizeCalendarTask(task, overrides = {}) {
    const normalized = {
        ...(task || {}),
        ...overrides,
    };

    return {
        ...normalized,
        assignee_ids: [...(normalized.assignee_ids || [])],
        follower_ids: [...(normalized.follower_ids || [])],
        dependencies: [...(normalized.dependencies || [])],
        dependents: [...(normalized.dependents || [])],
        comments: [...(normalized.comments || [])],
        activity: [...(normalized.activity || [])],
        subtasks: (normalized.subtasks || [])
            .filter((subtask) => !subtask.parent_task_id || subtask.parent_task_id === normalized.id)
            .map((subtask) => ({
                ...subtask,
                assignee_ids: [...(subtask.assignee_ids || [])],
                follower_ids: [...(subtask.follower_ids || [])],
                dependencies: [...(subtask.dependencies || [])],
                dependents: [...(subtask.dependents || [])],
                comments: [...(subtask.comments || [])],
                activity: [...(subtask.activity || [])],
                subtasks: [],
                parent_task_id: subtask.parent_task_id || normalized.id,
                parent_title: subtask.parent_title || normalized.title,
            })),
    };
}

function isCalendarSubtaskPanel() {
    return Boolean(calendarTaskParentStack.value.length || calendarTaskPanel.value?.parent_task_id);
}

function calendarPanelComments() {
    return calendarTaskPanel.value?.comments || [];
}

function calendarPanelActivity() {
    return calendarTaskPanel.value?.activity || [];
}

function visibleCalendarPanelComments() {
    const comments = calendarPanelComments();
    return calendarShowAllComments.value ? comments : comments.slice(0, 3);
}

function hiddenCalendarCommentsCount() {
    return Math.max(0, calendarPanelComments().length - 3);
}

function visibleCalendarPanelActivity() {
    const activity = calendarPanelActivity();
    return calendarShowAllActivity.value ? activity : activity.slice(0, 3);
}

function hiddenCalendarActivityCount() {
    return Math.max(0, calendarPanelActivity().length - 3);
}

function calendarSubtaskPayload(subtaskId) {
    const draft = calendarSubtaskDrafts.value[subtaskId] || {};

    return {
        title: draft.title || '',
        task_type: draft.task_type || 'task',
        status: draft.status || 'todo',
        priority: draft.priority || 'medium',
        project_id: draft.project_id || calendarTaskForm.project_id || '',
        client_id: draft.client_id || calendarTaskForm.client_id || '',
        service_id: draft.service_id || calendarTaskForm.service_id || '',
        start_date: draft.start_date || '',
        due_date: draft.due_date || '',
        due_time: draft.due_time || '',
        location: draft.location || '',
        description: draft.description || '',
        recurring_enabled: false,
        recurring_interval_value: '',
        recurring_interval_unit: '',
        recurring_mode: '',
        recurring_weekday: '',
        recurring_month_day: '',
    };
}

function saveCalendarSubtaskInline(subtask, delay = AUTOSAVE_IDLE_DELAY) {
    const payload = calendarSubtaskPayload(subtask.id);
    if (!String(payload.title).trim()) {
        setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'idle');
        return;
    }

    window.clearTimeout(calendarSubtaskAutosaveTimers[subtask.id]);
    setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'queued');
    setInlineState(calendarSubtaskAutosaveErrors, subtask.id, '');

    calendarSubtaskAutosaveTimers[subtask.id] = window.setTimeout(() => {
        const sequence = (calendarSubtaskAutosaveSequences[subtask.id] || 0) + 1;
        calendarSubtaskAutosaveSequences[subtask.id] = sequence;
        setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'saving');

        router.put(route('tasks.update', subtask.id), payload, {
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onSuccess: () => {
                if (sequence !== calendarSubtaskAutosaveSequences[subtask.id]) return;
                setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'saved');
                window.setTimeout(() => {
                    if (calendarSubtaskAutosaveStates.value[subtask.id] === 'saved') {
                        setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'idle');
                    }
                }, 1400);
            },
            onError: () => {
                if (sequence !== calendarSubtaskAutosaveSequences[subtask.id]) return;
                setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'error');
                setInlineState(calendarSubtaskAutosaveErrors, subtask.id, 'Non salvato');
            },
        });
    }, autosaveDelay(delay));
}

function setCalendarSubtaskStatus(subtask, done) {
    const wasDone = (calendarSubtaskDrafts.value[subtask.id]?.status || subtask.status) === 'done';
    calendarSubtaskStatusPulse.value = subtask.id;
    window.setTimeout(() => {
        if (calendarSubtaskStatusPulse.value === subtask.id) {
            calendarSubtaskStatusPulse.value = null;
        }
    }, 360);
    const status = done ? 'done' : 'todo';
    if (calendarSubtaskDrafts.value[subtask.id]) {
        calendarSubtaskDrafts.value[subtask.id].status = status;
    }

    setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'saving');
    setInlineState(calendarSubtaskAutosaveErrors, subtask.id, '');
    router.patch(route('tasks.status.update', subtask.id), { status }, {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onSuccess: () => {
            setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'saved');
            if (!wasDone && status === 'done') {
                window.dispatchEvent(new CustomEvent('centro:task-completed'));
            }
            window.setTimeout(() => {
                if (calendarSubtaskAutosaveStates.value[subtask.id] === 'saved') {
                    setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'idle');
                }
            }, 1400);
        },
        onError: () => {
            if (calendarSubtaskDrafts.value[subtask.id]) {
                calendarSubtaskDrafts.value[subtask.id].status = subtask.status;
            }
            setInlineState(calendarSubtaskAutosaveStates, subtask.id, 'error');
            setInlineState(calendarSubtaskAutosaveErrors, subtask.id, 'Non salvato');
        },
    });
}

function addCalendarSubtask() {
    const parentTaskId = calendarTaskPanel.value?.id || calendarTaskForm.id;
    if (!parentTaskId) return;

    const payload = {
        title: calendarSubtaskForm.title,
        priority: calendarSubtaskForm.priority || 'medium',
        due_date: calendarSubtaskForm.due_date || '',
        assignee_ids: [...calendarCreateSubtaskAssigneeIds.value],
    };

    router.post(route('tasks.subtasks.store', parentTaskId), payload, {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onSuccess: () => {
            refreshCalendarTaskPanelFromServer(parentTaskId);
            calendarSubtaskForm.reset();
            calendarCreateSubtaskAssigneeIds.value = page.props.auth?.user?.id ? [page.props.auth.user.id] : [];
            calendarSubtaskCreateAssigneeMenuOpen.value = false;
        },
    });
}

function removeCalendarSubtask(subtask) {
    const parentTaskId = calendarTaskPanel.value?.id || calendarTaskForm.id;
    remove(subtask, () => {
        router.delete(route('tasks.destroy', subtask.id), {
            data: { stay: true, confirmation: deleteConfirmText.value },
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onSuccess: () => {
                if (calendarTaskPanel.value) {
                    const nextTask = normalizeCalendarTask({
                        ...calendarTaskPanel.value,
                        subtasks: filteredCalendarSubtasks(calendarTaskPanel.value).filter((item) => item.id !== subtask.id),
                    });
                    calendarTaskPanel.value = nextTask;
                    rememberCalendarRowOverride(nextTask);
                    hydrateCalendarTaskRelated(nextTask);
                }
                refreshCalendarTaskPanelFromServer(parentTaskId);
            },
            onFinish: cancelDelete,
        });
    });
}

function removeCalendarTask() {
    if (!calendarTaskForm.id) return;
    calendarTaskActionMenuOpen.value = false;

    remove({ ...calendarTaskPanel.value, id: calendarTaskForm.id, title: calendarTaskForm.title || 'Task' }, () => {
        router.delete(route('tasks.destroy', calendarTaskForm.id), {
            data: { stay: true, confirmation: deleteConfirmText.value },
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onSuccess: closeCalendarTaskPanel,
            onFinish: cancelDelete,
        });
    });
}

async function copyCalendarTaskLink() {
    if (!calendarTaskForm.id) return;
    calendarTaskActionMenuOpen.value = false;
    const href = route('tasks.show', calendarTaskForm.id);
    const absoluteHref = href.startsWith('http') ? href : `${window.location.origin}${href}`;

    if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(absoluteHref);
    }
}

function duplicateCalendarTask() {
    if (!calendarTaskForm.id) return;
    calendarTaskActionMenuOpen.value = false;
    router.post(route('tasks.duplicate', calendarTaskForm.id), {}, {
        preserveScroll: true,
        preserveState: true,
    });
}

function printCalendarTask() {
    calendarTaskActionMenuOpen.value = false;
    window.print();
}

function toggleCalendarTaskActionMenu(event = null) {
    const nextOpen = !calendarTaskActionMenuOpen.value;
    if (nextOpen) requestFloatingUiClose();
    calendarTaskActionMenuStyle.value = dropdownMenuStyleFromEvent(event, 220);
    calendarTaskActionMenuOpen.value = nextOpen;
}

function calendarCommentPayload(commentId) {
    return {
        content: calendarCommentDrafts.value[commentId]?.content || '',
    };
}

function saveCalendarCommentInline(comment, delay = AUTOSAVE_IDLE_DELAY) {
    updateCalendarCommentFromEditor(comment.id);
    const payload = calendarCommentPayload(comment.id);
    if (!String(payload.content).trim()) {
        setInlineState(calendarCommentAutosaveStates, comment.id, 'idle');
        return;
    }

    window.clearTimeout(calendarCommentAutosaveTimers[comment.id]);
    setInlineState(calendarCommentAutosaveStates, comment.id, 'queued');
    setInlineState(calendarCommentAutosaveErrors, comment.id, '');

    calendarCommentAutosaveTimers[comment.id] = window.setTimeout(() => {
        const sequence = (calendarCommentAutosaveSequences[comment.id] || 0) + 1;
        calendarCommentAutosaveSequences[comment.id] = sequence;
        setInlineState(calendarCommentAutosaveStates, comment.id, 'saving');

        router.put(route('tasks.comments.update', [calendarTaskForm.id, comment.id]), payload, {
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onSuccess: () => {
                if (sequence !== calendarCommentAutosaveSequences[comment.id]) return;
                setInlineState(calendarCommentAutosaveStates, comment.id, 'saved');
                window.setTimeout(() => {
                    if (calendarCommentAutosaveStates.value[comment.id] === 'saved') {
                        setInlineState(calendarCommentAutosaveStates, comment.id, 'idle');
                    }
                }, 1400);
            },
            onError: () => {
                if (sequence !== calendarCommentAutosaveSequences[comment.id]) return;
                setInlineState(calendarCommentAutosaveStates, comment.id, 'error');
                setInlineState(calendarCommentAutosaveErrors, comment.id, 'Non salvato');
            },
        });
    }, autosaveDelay(delay));
}

function addCalendarComment() {
    if (!calendarTaskForm.id) return;

    updateCalendarCommentFromEditor('new');
    if (!String(calendarCommentForm.content || '').trim()) return;

    calendarCommentForm.post(route('tasks.comments.store', calendarTaskForm.id), {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onSuccess: () => {
            calendarCommentForm.reset();
            refreshCalendarCommentEditor('new');
        },
    });
}

function removeCalendarComment(comment) {
    remove({ ...comment, title: 'Commento' }, () => {
        router.delete(route('tasks.comments.destroy', [calendarTaskForm.id, comment.id]), {
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onFinish: cancelDelete,
        });
    });
}

function editCalendarComment(comment) {
    calendarEditingCommentId.value = comment.id;
    if (!calendarCommentDrafts.value[comment.id]) {
        calendarCommentDrafts.value = {
            ...calendarCommentDrafts.value,
            [comment.id]: { content: comment.content || '' },
        };
    }
    refreshCalendarCommentEditor(comment.id);
}

function stopEditingCalendarComment(comment) {
    if (calendarEditingCommentId.value !== comment.id) return;

    saveCalendarCommentInline(comment, 0);
    calendarEditingCommentId.value = null;
}

function calendarTaskPayload() {
    return {
        title: calendarTaskForm.title,
        description: calendarTaskForm.description,
        project_id: calendarTaskForm.project_id || null,
        client_id: calendarTaskForm.client_id || null,
        service_id: calendarTaskForm.service_id || null,
        task_type: calendarTaskForm.task_type,
        status: calendarTaskForm.status,
        priority: calendarTaskForm.priority,
        start_date: calendarTaskForm.start_date || null,
        due_date: calendarTaskForm.due_date || null,
        due_time: calendarTaskForm.due_time || null,
        location: calendarTaskForm.location || null,
        recurring_enabled: Boolean(calendarTaskForm.recurring_enabled),
        recurring_interval_value: calendarTaskForm.recurring_enabled ? (calendarTaskForm.recurring_interval_value || 1) : null,
        recurring_interval_unit: calendarTaskForm.recurring_enabled ? (calendarTaskForm.recurring_interval_unit || 'week') : null,
        recurring_mode: calendarTaskForm.recurring_enabled ? (calendarTaskForm.recurring_mode || 'fixed') : null,
        recurring_weekday: calendarTaskForm.recurring_enabled ? calendarTaskForm.recurring_weekday : null,
        recurring_month_day: calendarTaskForm.recurring_enabled ? calendarTaskForm.recurring_month_day : null,
        assignee_ids: [...(calendarTaskForm.assignee_ids || [])],
        follower_ids: [...(calendarTaskForm.follower_ids || [])],
    };
}

function saveCalendarTaskInline(delay = AUTOSAVE_IDLE_DELAY) {
    window.clearTimeout(calendarTaskAutosaveTimer);
    calendarTaskAutosaveTimer = null;
    if (calendarTaskPanel.value?.google_event_id || calendarTaskPanel.value?.teamleader_meeting_id) return;
    if (!String(calendarTaskForm.title || '').trim()) return;

    calendarTaskAutosaveState.value = 'queued';
    calendarTaskAutosaveError.value = '';

    const persist = () => {
        // Wait for the creation response and its ID before sending further edits.
        if (calendarTaskForm.processing) {
            calendarTaskAutosaveTimer = window.setTimeout(persist, 150);
            return;
        }
        if (!String(calendarTaskForm.title || '').trim()) return;
        calendarTaskAutosaveTimer = null;
        const sequence = calendarTaskAutosaveSequence + 1;
        calendarTaskAutosaveSequence = sequence;
        calendarTaskAutosaveState.value = 'saving';
        const requestOptions = {
            preserveScroll: true,
            preserveState: true,
            only: ['rows', 'errors', 'flash'],
            onSuccess: () => {
                if (sequence !== calendarTaskAutosaveSequence) return;
                const createdId = page.props.flash?.created_id;
                if (!calendarTaskForm.id && createdId) {
                    calendarTaskForm.id = createdId;
                    if (!calendarTaskPanelClosedByUser.value) {
                        calendarTaskPanelOpen.value = true;
                    }
                    calendarTaskPanelMode.value = 'edit';
                    calendarTaskPanel.value = {
                        ...(calendarTaskPanel.value || {}),
                        id: createdId,
                        title: calendarTaskForm.title,
                        task_type: calendarTaskForm.task_type,
                        status: calendarTaskForm.status,
                        priority: calendarTaskForm.priority,
                        start_date: calendarTaskForm.start_date,
                        due_date: calendarTaskForm.due_date,
                        due_time: calendarTaskForm.due_time,
                    };
                    calendarTaskForm.defaults({
                        id: createdId,
                        title: calendarTaskForm.title,
                        description: calendarTaskForm.description,
                        project_id: calendarTaskForm.project_id,
                        client_id: calendarTaskForm.client_id,
                        service_id: calendarTaskForm.service_id,
                        task_type: calendarTaskForm.task_type,
                        status: calendarTaskForm.status,
                        priority: calendarTaskForm.priority,
                        start_date: calendarTaskForm.start_date,
                        due_date: calendarTaskForm.due_date,
                        due_time: calendarTaskForm.due_time,
                        location: calendarTaskForm.location,
                        recurring_enabled: calendarTaskForm.recurring_enabled,
                        recurring_interval_value: calendarTaskForm.recurring_interval_value,
                        recurring_interval_unit: calendarTaskForm.recurring_interval_unit,
                        recurring_mode: calendarTaskForm.recurring_mode,
                        recurring_weekday: calendarTaskForm.recurring_weekday,
                        recurring_month_day: calendarTaskForm.recurring_month_day,
                        assignee_ids: [...(calendarTaskForm.assignee_ids || [])],
                        follower_ids: [...(calendarTaskForm.follower_ids || [])],
                    });
                }
                calendarTaskAutosaveState.value = calendarTaskAutosaveTimer ? 'queued' : 'saved';
                window.setTimeout(() => {
                    if (calendarTaskAutosaveState.value === 'saved') {
                        calendarTaskAutosaveState.value = 'idle';
                    }
                }, 1400);
            },
            onError: () => {
                if (sequence !== calendarTaskAutosaveSequence) return;
                calendarTaskAutosaveState.value = 'error';
                calendarTaskAutosaveError.value = calendarTaskForm.id ? 'Non salvato' : 'Non creata';
            },
            onFinish: () => {
                if (calendarTaskForm.id && !calendarTaskPanelClosedByUser.value) {
                    calendarTaskPanelOpen.value = true;
                }
                calendarTaskForm.transform((data) => data);
            },
        };

        calendarTaskForm.transform(() => calendarTaskPayload());
        if (calendarTaskForm.id) {
            calendarTaskForm.put(route('tasks.update', calendarTaskForm.id), requestOptions);
        } else {
            calendarTaskForm.post(route('tasks.store'), requestOptions);
        }
    };
    if (delay > 0) calendarTaskAutosaveTimer = window.setTimeout(persist, delay);
    else persist();
}

function setCalendarTaskType(type) {
    calendarTaskForm.task_type = type;
    if (type === 'meeting') {
        calendarTaskForm.project_id = '';
        calendarTaskForm.recurring_enabled = false;
        calendarTaskForm.due_time = calendarTaskForm.due_time || '09:00';
    } else {
        calendarTaskForm.location = '';
        if (type === 'ongoing') calendarTaskForm.project_id = '';
    }
    saveCalendarTaskInline(0);
}

function toggleCalendarTaskComplete() {
    if (!calendarTaskForm.id) return;
    const willComplete = calendarTaskForm.status !== 'done';
    if (willComplete && blockedDependencyCount(calendarTaskPanel.value) > 0) {
        calendarTaskAutosaveState.value = 'error';
        calendarTaskAutosaveError.value = 'Task bloccata dalle dipendenze.';
        return;
    }
    const nextStatus = willComplete ? 'done' : 'todo';
    calendarTaskStatusPulse.value = true;
    window.setTimeout(() => {
        calendarTaskStatusPulse.value = false;
    }, 360);
    calendarTaskForm.status = nextStatus;
    router.patch(route('tasks.status.update', calendarTaskForm.id), { status: nextStatus }, {
        preserveScroll: true,
        preserveState: true,
        only: ['rows', 'errors', 'flash'],
        onSuccess: () => {
            calendarTaskAutosaveError.value = '';
            if (willComplete) {
                window.dispatchEvent(new CustomEvent('centro:task-completed'));
            }
        },
        onError: (errors) => {
            calendarTaskForm.status = willComplete ? 'todo' : 'done';
            calendarTaskAutosaveState.value = 'error';
            calendarTaskAutosaveError.value = errors.status || 'Task bloccata dalle dipendenze.';
        },
    });
}

function setCalendarTaskStatusFromSelect(value) {
    if (value === 'done' && blockedDependencyCount(calendarTaskPanel.value) > 0) {
        calendarTaskForm.status = calendarTaskPanel.value?.status || 'todo';
        calendarTaskAutosaveState.value = 'error';
        calendarTaskAutosaveError.value = 'Task bloccata dalle dipendenze.';
        return;
    }
    calendarTaskAutosaveError.value = '';
    saveCalendarTaskInline(0);
}

function openCalendarCreateMenu(date, event) {
    if (calendarHolidays.value[date]) return;
    const nextDate = calendarCreateDate.value === date ? null : date;
    if (nextDate) requestFloatingUiClose();
    calendarCreateDate.value = nextDate;
    if (nextDate) {
        const rect = event.currentTarget.getBoundingClientRect();
        const height = 116;
        calendarCreateMenuStyle.value = {
            left: `${Math.max(12, Math.min(rect.right - 176, window.innerWidth - 188))}px`,
            top: `${Math.max(12, rect.bottom + height + 8 <= window.innerHeight - 12 ? rect.bottom + 8 : rect.top - height - 8)}px`,
            maxHeight: 'calc(100dvh - 24px)',
        };
    }
}

function dismissCalendarCreateMenu(event) {
    if (event.type === 'keydown' && event.key !== 'Escape') return;
    if (event.type === 'scroll' && event.target instanceof Element && event.target.closest('[data-calendar-create-menu]')) return;
    calendarCreateDate.value = null;
}

function closeCalendarCreateMenuOnOutside(event) {
    if (event?.target instanceof Element && event.target.closest('[data-calendar-create-menu]')) return;

    calendarCreateDate.value = null;
}

watch(
    () => props.rows,
    (rows) => {
        taskLiveRows.value = null;
        calendarLiveRows.value = null;
        refreshCalendarTaskPanelFromRows(calendarRowsWithOverrides(rows));
    },
);

watch(
    calendarTaskPanelOpen,
    (open) => {
        if (typeof document === 'undefined') return;

        if (open) {
            calendarBodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            return;
        }

        document.body.style.overflow = calendarBodyOverflow;
    },
);

onMounted(() => {
    window.addEventListener('resize', dismissCalendarCreateMenu);
    document.addEventListener('scroll', dismissCalendarCreateMenu, true);
    document.addEventListener('keydown', dismissCalendarCreateMenu);
    document.addEventListener('pointerdown', closeCalendarCreateMenuOnOutside, true);
    document.addEventListener('pointerdown', closeCalendarSubtaskAssigneeMenuOnOutside, true);
    document.addEventListener('pointerdown', closeCalendarPeopleMenuOnOutside, true);
    document.addEventListener('pointerdown', closeProjectPeopleMenuOnOutside, true);
    document.addEventListener('pointerdown', closeTaskPeopleMenuOnOutside, true);
    document.addEventListener('pointerdown', closeTaskSearchSelectOnOutside, true);
    window.addEventListener('centro:close-floating-ui', closeCentroIndexFloatingUi);
    if (props.section === 'calendar') {
        centerCalendarScroll();
    }
});

watch(
    () => props.rows,
    (rows) => {
        if (props.section !== 'absences') return;
        const nextDrafts = {};
        (rows || []).forEach((row) => {
            nextDrafts[row.id] = absenceDrafts.value[row.id] || {
                type: row.type || 'vacation',
                start_date: row.start_date || '',
                end_date: row.end_date || row.start_date || '',
                start_time: row.start_time ? String(row.start_time).slice(0, 5) : '',
                end_time: row.end_time ? String(row.end_time).slice(0, 5) : '',
                inps_code: row.inps_code || '',
                status: row.status || 'pending',
                notes: row.notes || '',
            };
        });
        absenceDrafts.value = nextDrafts;
    },
    { immediate: true },
);
onUnmounted(() => {
    window.removeEventListener('resize', dismissCalendarCreateMenu);
    document.removeEventListener('scroll', dismissCalendarCreateMenu, true);
    document.removeEventListener('keydown', dismissCalendarCreateMenu);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = calendarBodyOverflow;
    }
    document.removeEventListener('pointerdown', closeCalendarCreateMenuOnOutside, true);
    document.removeEventListener('pointerdown', closeCalendarSubtaskAssigneeMenuOnOutside, true);
    document.removeEventListener('pointerdown', closeCalendarPeopleMenuOnOutside, true);
    document.removeEventListener('pointerdown', closeProjectPeopleMenuOnOutside, true);
    document.removeEventListener('pointerdown', closeTaskPeopleMenuOnOutside, true);
    document.removeEventListener('pointerdown', closeTaskSearchSelectOnOutside, true);
    window.removeEventListener('centro:close-floating-ui', closeCentroIndexFloatingUi);
    window.clearTimeout(calendarScrollTimer);
    cancelClientServicesDrag();
    stopClientServicesAutoScroll();
});

function toggleTaskDone(task) {
    const willComplete = task.status !== 'done';
    if (willComplete && blockedDependencyCount(task) > 0) return;

    router.patch(route('tasks.status.update', task.id), {
        status: task.status === 'done' ? 'todo' : 'done',
    }, {
        preserveScroll: true,
        onSuccess: () => {
            if (willComplete) {
                window.dispatchEvent(new CustomEvent('centro:task-completed'));
            }
        },
    });
}

function startCalendarDrag(task, event) {
    if (task.google_event_id || task.teamleader_meeting_id) { event?.preventDefault(); return; }
    calendarMoveError.value = '';
    if (event?.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', task.id);
    }
    const original = calendarRowsWithOverrides().find((row) => row.id === task.id) || task;
    calendarDraggedTask.value = {
        id: original.id,
        start_date: original.start_date,
        due_date: original.due_date,
    };
}

function endCalendarDrag() {
    calendarDraggedTask.value = null;
    calendarDropDate.value = null;
}

function calendarDateAtPointer(event) {
    const cell = document.elementsFromPoint(event.clientX, event.clientY)
        .find((element) => element instanceof HTMLElement && element.hasAttribute('data-calendar-date'));
    return cell?.dataset.calendarDate || null;
}

function hoverCalendarTaskDrop(event) {
    if (!calendarDraggedTask.value) return;
    const date = calendarDateAtPointer(event);
    calendarDropDate.value = date && !calendarHolidays.value[date] ? date : null;
}

function moveCalendarTask(event) {
    const date = calendarDateAtPointer(event);
    const task = calendarDraggedTask.value;
    if (!task || !task.due_date || !date || calendarHolidays.value[date]) {
        if (date && calendarHolidays.value[date]) calendarMoveError.value = 'Non puoi spostare una task su una festività.';
        endCalendarDrag();
        return;
    }

    const payload = movedTaskDates(task, date);

    if (Object.keys(calendarHolidays.value).some((holiday) => holiday >= date && holiday <= payload.due_date)) {
        calendarMoveError.value = 'Lo spostamento includerebbe una festività. Scegli un altro giorno.';
        endCalendarDrag();
        return;
    }

    if (payload.due_date === task.due_date && (payload.start_date || null) === (task.start_date || null)) {
        endCalendarDrag();
        return;
    }

    router.patch(route('tasks.schedule.update', task.id), payload, {
        preserveScroll: true,
        onSuccess: () => {
            // A drawer snapshot must not mask dates just returned by the server.
            const overrides = { ...calendarRowOverrides.value };
            delete overrides[task.id];
            calendarRowOverrides.value = overrides;
            refreshCalendarTaskPanelFromRows();
        },
        onError: (errors) => {
            calendarMoveError.value = errors.due_date || errors.start_date || 'Spostamento non riuscito. Riprova.';
        },
        onFinish: endCalendarDrag,
    });
}

function taskSpansDate(row, date) {
    if (!row.due_date) return false;

    const start = row.start_date && row.start_date <= row.due_date ? row.start_date : row.due_date;
    return start <= date && row.due_date >= date;
}

function taskSpanRole(row, date) {
    const start = row.start_date && row.start_date <= row.due_date ? row.start_date : row.due_date;
    if (start === row.due_date) return 'single';
    if (date === start) return 'start';
    if (date === row.due_date) return 'end';
    return 'middle';
}

function taskSpanClass(task) {
    return 'rounded-xl';
}

function taskDateRange(task) {
    if (!task?.due_date) {
        return { start: null, end: null };
    }

    const start = task.start_date && task.start_date <= task.due_date ? task.start_date : task.due_date;
    return { start, end: task.due_date };
}

function isMultiDayTask(task) {
    const { start, end } = taskDateRange(task);
    return Boolean(start && end && start !== end);
}

function calendarMonthEndDate(sectionMonth) {
    return sectionMonth.cells[sectionMonth.cells.length - 1].date;
}

function isCalendarTaskBarStart(cell, task) {
    if (!cell?.date || !isMultiDayTask(task)) return true;

    const { start } = taskDateRange(task);
    return cell.date === start || cell.weekday === 0 || (cell.day === 1 && !cell.outsideMonth);
}

function calendarTaskRenderClass(cell, task) {
    if (isCalendarTaskBarStart(cell, task)) return '';
    return 'invisible pointer-events-none';
}

function calendarTaskBarStyle(sectionMonth, cell, task) {
    if (!sectionMonth || !cell || !isMultiDayTask(task) || !isCalendarTaskBarStart(cell, task)) {
        return {};
    }

    const { end } = taskDateRange(task);
    const weekEnd = addDays(cell.date, 6 - cell.weekday);
    const monthEnd = calendarMonthEndDate(sectionMonth);
    let visibleEnd = [end, weekEnd, monthEnd].sort()[0];

    if (compactWeekend.value && cell.weekday < 5) {
        visibleEnd = [visibleEnd, addDays(cell.date, 4 - cell.weekday)].sort()[0];
    }

    const spanDays = Math.max(1, daysBetween(cell.date, visibleEnd) + 1);

    return {
        width: `calc(${spanDays * 100}% + ${(spanDays - 1) * 17}px)`,
        zIndex: 20,
    };
}

function taskTypeClass(type) {
    return {
        meeting: 'task-tone task-tone-meeting border-violet-200 bg-violet-50 text-violet-800',
        ongoing: 'task-tone task-tone-ongoing border-amber-200 bg-amber-50 text-amber-800',
        project: 'task-tone task-tone-project border-blue-200 bg-blue-50 text-blue-800',
        task: 'task-tone task-tone-project border-blue-200 bg-blue-50 text-blue-800',
    }[type || 'task'] || 'border-gray-200 bg-gray-50 text-gray-800';
}

function tasksForDay(date) {
    return calendarRowsWithOverrides()
        .filter((row) => row.parent_task_id === null || row.parent_task_id === undefined || row.parent_task_id === '')
        .filter((row) => taskSpansDate(row, date))
        .filter((row) => {
            if (calendarType.value === 'all') return true;
            if (calendarType.value === 'task') return ['task', 'project'].includes(row.task_type || 'task');

            return (row.task_type || 'task') === calendarType.value;
        })
        .filter((row) => {
            if (calendarUnassignedOnly.value) return !(row.assignee_ids || []).length;
            if (!calendarUserIds.value.length) return true;
            const people = [...(row.assignee_ids || []), ...(row.follower_ids || [])];

            return calendarUserIds.value.some((userId) => people.includes(userId));
        })
        .map((row) => normalizeCalendarTask(row, { spanRole: taskSpanRole(row, date) }))
        .sort((a, b) => `${a.due_time || '99:99'}${a.title}`.localeCompare(`${b.due_time || '99:99'}${b.title}`));
}

function isCalendarDayExpanded(date) {
    return expandedCalendarDays.value.includes(date);
}

function expandCalendarDay(date) {
    if (!date || isCalendarDayExpanded(date)) return;
    expandedCalendarDays.value = [...expandedCalendarDays.value, date];
}

function collapseCalendarDay(date) {
    if (!date) return;
    expandedCalendarDays.value = expandedCalendarDays.value.filter((expandedDate) => expandedDate !== date);
}

function hiddenCalendarTaskCount(cell) {
    const slots = cell.taskSlots || cell.tasks;
    const shown = slots.slice(0, Math.max(2, cell.spanningSlotCount || 0));
    return Math.max(0, cell.tasks.length - shown.filter((task) => !task.placeholder).length);
}

function visibleCalendarTasks(cell) {
    const slots = cell.taskSlots || cell.tasks;
    if (isCalendarDayExpanded(cell.date)) return slots;
    return slots.slice(0, Math.max(2, cell.spanningSlotCount || 0));
}

function calendarWeekVisibleTaskCount(sectionMonth, cell) {
    if (!sectionMonth || !cell || cell.empty) return 2;

    return Math.max(
        2,
        ...sectionMonth.cells
            .filter((item) => !item.empty && item.weekIndex === cell.weekIndex)
            .filter((item) => !(compactWeekend.value && item.weekend))
            .map((item) => visibleCalendarTasks(item).length),
    );
}

function calendarDayStyle(sectionMonth, cell) {
    if (!cell || cell.empty || (compactWeekend.value && cell.weekend)) {
        return {};
    }

    const visibleCount = calendarWeekVisibleTaskCount(sectionMonth, cell);
    return {
        minHeight: `${200 + Math.max(0, visibleCount - 2) * 54}px`,
    };
}
</script>

<template>
    <TaskMentions :task-id="calendarTaskPanelOpen ? calendarTaskPanel?.id : null" />
    <Head :title="projectArchive ? 'Archivio progetti' : clientArchive ? 'Archivio clienti' : title" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-1">
                <Link v-if="section === 'clients' && clientArchive" :href="route('clients.index')" class="inline-flex w-fit items-center gap-1 text-sm font-semibold text-gray-500 transition hover:text-[hsl(var(--primary-app))]">
                    <ChevronLeft class="h-4 w-4" :stroke-width="1.7" />
                    Torna ai clienti
                </Link>
                <Link v-if="projectArchive" :href="route('projects.index')" class="inline-flex w-fit items-center gap-1 text-sm font-semibold text-gray-500 transition hover:text-[hsl(var(--primary-app))]">
                    <ChevronLeft class="h-4 w-4" :stroke-width="1.7" />Torna ai progetti
                </Link>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">{{ projectArchive ? 'Archivio progetti' : clientArchive ? 'Archivio clienti' : title }}</h2>
                <p v-if="!clientArchive && !projectArchive" class="text-sm text-gray-500">{{ description }}</p>
            </div>
        </template>

        <div v-if="formOpen && canWrite" class="fixed inset-0 z-[5000] flex items-center justify-center bg-gray-900/40 px-4 py-6" @click.self="resetForm">
            <div :class="modalPanelClass">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">{{ formTitle }}</h3>
                    <button type="button" class="icon-btn" @click="resetForm">
                        <span class="sr-only">Chiudi</span>
                        <X class="h-4 w-4" :stroke-width="1.7" />
                    </button>
                </div>

                <form :class="modalFormClass" @focusin.capture="closeTaskPeopleMenuOnOutside" @pointerdown.capture="closeTaskPeopleMenuOnOutside" @submit.prevent="submit">
                    <section v-if="section === 'projects' && !editing" class="rounded-[var(--radius)] border border-gray-100 bg-gray-50/80 p-4 md:col-span-3">
                        <div class="mb-3">
                            <h4 class="text-sm font-semibold text-gray-900">Crea da modello</h4>
                            <p class="mt-1 text-xs text-gray-500">Se scegli un modello, il progetto verrà creato con fasi e task già programmate dalla data di avvio.</p>
                        </div>
                        <div class="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_180px]">
                            <div class="flex flex-col gap-1.5">
                                <label class="block text-sm font-medium leading-5 text-gray-700">Modello</label>
                                <AppSelect v-model="form.template_id" :options="projectTemplateOptions" searchable />
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label class="block text-sm font-medium leading-5 text-gray-700">Data avvio</label>
                                <AppDateInput v-model="form.template_start_date" />
                            </div>
                        </div>
                    </section>

                    <template
                        v-for="field in fields"
                        :key="field.name"
                    >
                        <div v-if="section === 'tasks' && field.name === 'recurring_enabled'" ref="taskPeopleMenu" class="grid gap-3 md:col-span-6 sm:grid-cols-2">
                            <div class="relative" data-task-people-field="assignee_ids">
                                <label class="block text-sm font-medium text-gray-700">{{ form.task_type === 'meeting' ? 'Partecipanti' : 'Assegnatari' }}</label>
                                <button type="button" class="form-control task-people-control flex items-center justify-between gap-3 text-left" @click.stop="toggleTaskPeopleMenu('assignee_ids')">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="flex -space-x-2">
                                            <UserAvatar v-for="user in selectedFormUsers('assignee_ids').slice(0, 3)" :key="`assignee-preview-${user.id}`" :user="user" size="xs" class="ring-2 ring-white" />
                                        </span>
                                        <span class="truncate">{{ taskPeopleLabel('assignee_ids') }}</span>
                                    </span>
                                    <ChevronDown :class="['h-4 w-4 shrink-0 text-gray-400 transition', taskPeopleMenuOpen === 'assignee_ids' ? 'rotate-180' : '']" :stroke-width="1.7" />
                                </button>
                                <div v-if="taskPeopleMenuOpen === 'assignee_ids'" class="app-popover field-dropdown-menu absolute left-0 right-0 top-full z-[5300] mt-2 p-3" @click.stop>
                                    <div class="people-avatar-picker max-h-44">
                                        <button
                                            v-for="user in users"
                                            :key="`modal-assignee-${user.id}`"
                                            type="button"
                                            :class="personAvatarClass((form.assignee_ids || []).includes(user.id))"
                                            :aria-pressed="(form.assignee_ids || []).includes(user.id)"
                                            :aria-label="`${(form.assignee_ids || []).includes(user.id) ? 'Rimuovi' : 'Assegna'} ${user.name || user.email}`"
                                            :title="user.name || user.email"
                                            @click="toggleFormPerson('assignee_ids', user.id)"
                                        >
                                            <UserAvatar :user="user" size="md" />
                                        </button>
                                        <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="relative" data-task-people-field="follower_ids">
                                <label class="block text-sm font-medium text-gray-700">Follower</label>
                                <button type="button" class="form-control task-people-control flex items-center justify-between gap-3 text-left" @click.stop="toggleTaskPeopleMenu('follower_ids')">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="flex -space-x-2">
                                            <UserAvatar v-for="user in selectedFormUsers('follower_ids').slice(0, 3)" :key="`follower-preview-${user.id}`" :user="user" size="xs" class="ring-2 ring-white" />
                                        </span>
                                        <span class="truncate">{{ taskPeopleLabel('follower_ids') }}</span>
                                    </span>
                                    <ChevronDown :class="['h-4 w-4 shrink-0 text-gray-400 transition', taskPeopleMenuOpen === 'follower_ids' ? 'rotate-180' : '']" :stroke-width="1.7" />
                                </button>
                                <div v-if="taskPeopleMenuOpen === 'follower_ids'" class="app-popover field-dropdown-menu absolute left-0 right-0 top-full z-[5300] mt-2 p-3" @click.stop>
                                    <div class="people-avatar-picker max-h-44">
                                        <button
                                            v-for="user in users"
                                            :key="`modal-follower-${user.id}`"
                                            type="button"
                                            :class="personAvatarClass((form.follower_ids || []).includes(user.id))"
                                            :aria-pressed="(form.follower_ids || []).includes(user.id)"
                                            :aria-label="`${(form.follower_ids || []).includes(user.id) ? 'Rimuovi follower' : 'Aggiungi follower'} ${user.name || user.email}`"
                                            :title="user.name || user.email"
                                            @click="toggleFormPerson('follower_ids', user.id)"
                                        >
                                            <UserAvatar :user="user" size="md" />
                                        </button>
                                        <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <section v-if="section === 'tasks' && field.name === 'recurring_enabled' && !editing" class="rounded-md border border-gray-100 bg-gray-50/90 p-3 md:col-span-6">
                            <div class="mb-3">
                                <h4 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Dipendenze</h4>
                                <p class="mt-1 text-xs text-gray-500">Imposta se la nuova task è bloccata da altre task o se blocca task già aperte.</p>
                            </div>
                            <div class="grid gap-2 md:grid-cols-[170px_minmax(0,1fr)]">
                                <AppSelect
                                    v-model="formDependencyDirection"
                                    :options="taskDependencyDirectionOptions"
                                    placeholder="Tipo relazione"
                                />
                                <AppSelect
                                    v-model="formDependencyToAdd"
                                    :options="formTaskDependencySelectOptions()"
                                    :placeholder="formDependencyDirection === 'blocks' ? 'Scegli task bloccata' : 'Scegli task bloccante'"
                                    searchable
                                    @change="addFormTaskDependency"
                                />
                            </div>
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Bloccata da</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span
                                            v-for="dependency in selectedFormDependencies()"
                                            :key="`form-dependency-${dependency.id}`"
                                            class="inline-flex max-w-full items-center gap-2 rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-700"
                                        >
                                            <span class="truncate">{{ dependency.title }}</span>
                                            <button type="button" class="text-current opacity-60 transition hover:opacity-100" title="Rimuovi dipendenza" @click="removeFormTaskDependency(dependency.id)">
                                                <X class="h-3.5 w-3.5" :stroke-width="1.8" />
                                            </button>
                                        </span>
                                        <span v-if="!selectedFormDependencies().length" class="text-xs text-gray-500">Nessuna task.</span>
                                    </div>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Blocca</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span
                                            v-for="dependent in selectedFormDependents()"
                                            :key="`form-dependent-${dependent.id}`"
                                            class="inline-flex max-w-full items-center gap-2 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-gray-600"
                                        >
                                            <span class="truncate">{{ dependent.title }}</span>
                                            <button type="button" class="text-current opacity-60 transition hover:opacity-100" title="Rimuovi relazione" @click="removeFormTaskDependent(dependent.id)">
                                                <X class="h-3.5 w-3.5" :stroke-width="1.8" />
                                            </button>
                                        </span>
                                        <span v-if="!selectedFormDependents().length" class="text-xs text-gray-500">Nessuna task.</span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="form.errors.dependencies" class="mt-2 text-sm text-red-600">{{ form.errors.dependencies }}</div>
                        </section>

                        <div
                            v-show="shouldShowField(field)"
                            :class="modalFieldClass(field)"
                        >
                            <label class="block text-sm font-medium text-gray-700">{{ field.label }}<span v-if="section === 'tasks' && field.name === 'project_id' && ['task', 'project'].includes(form.task_type)"> *</span></label>
                            <div v-if="section === 'tasks' && field.name === 'description'" class="mt-1 overflow-hidden rounded-[var(--radius-sm)] border border-gray-200 bg-white/90 shadow-inner">
                                <div class="flex flex-wrap items-center gap-1 border-b border-gray-100 bg-gray-50/80 px-2 py-1.5">
                                    <button type="button" class="icon-btn h-8 w-8" title="Grassetto" @click="runTaskEditorCommand('bold')">
                                        <Bold class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Corsivo" @click="runTaskEditorCommand('italic')">
                                        <Italic class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Sottolineato" @click="runTaskEditorCommand('underline')">
                                        <Underline class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <ClearFormattingButton class="icon-btn h-8 w-8" :editor="() => taskDescriptionEditor" />
                                    <span class="mx-1 h-5 w-px bg-gray-200"></span>
                                    <button type="button" class="icon-btn h-8 w-8" title="Titolo" @click="runTaskEditorCommand('formatBlock', 'h3')">
                                        <Heading3 class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Testo normale" @click="runTaskEditorCommand('formatBlock', 'p')">
                                        <span class="text-xs font-semibold">P</span>
                                    </button>
                                    <span class="mx-1 h-5 w-px bg-gray-200"></span>
                                    <button type="button" class="icon-btn h-8 w-8" title="Elenco puntato" @click="runTaskEditorCommand('insertUnorderedList')">
                                        <List class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Elenco numerato" @click="runTaskEditorCommand('insertOrderedList')">
                                        <ListOrdered class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Citazione" @click="runTaskEditorCommand('formatBlock', 'blockquote')">
                                        <Quote class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <button type="button" class="icon-btn h-8 w-8" title="Link" @click="addTaskEditorLink">
                                        <Link2 class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                </div>
                                <div
                                    ref="taskDescriptionEditor"
                                    v-description-links
                                    class="min-h-28 px-3 py-2 text-sm leading-6 text-gray-800 outline-none"
                                    contenteditable="true"
                                    data-placeholder="Aggiungi una descrizione..."
                                    @input="updateTaskDescriptionFromEditor"
                                ></div>
                            </div>
                            <textarea v-else-if="field.type === 'textarea'" v-model="form[field.name]" :rows="section === 'tasks' ? 3 : 4" class="form-control" />
                            <ClientSelect v-else-if="section === 'tasks' && field.type === 'client'" v-model="form[field.name]" :clients="clients" />
                            <div v-else-if="isTaskSearchSelect(field)" class="relative" :data-task-search-field="field.name">
                                <button
                                    type="button"
                                    class="form-control flex h-[38px] items-center justify-between gap-3 text-left"
                                    @click.stop="toggleTaskSearchSelect(field)"
                                >
                                    <span class="truncate">{{ taskSearchSelectLabel(field) }}</span>
                                    <ChevronDown :class="['h-4 w-4 shrink-0 text-gray-400 transition', taskSearchSelectOpen === field.name ? 'rotate-180' : '']" :stroke-width="1.7" />
                                </button>
                                <div
                                    v-if="taskSearchSelectOpen === field.name"
                                    class="app-popover field-dropdown-menu absolute left-0 right-0 top-full z-[5300] mt-2 p-3"
                                    @click.stop
                                >
                                    <ClearableSearchInput
                                        v-model="taskSearchSelectQueries[field.name]"
                                        input-class="mt-0"
                                        :placeholder="`Cerca ${field.label.toLowerCase()}...`"
                                        autocomplete="off"
                                    />
                                    <div class="mt-2 max-h-48 overflow-y-auto pr-1">
                                        <button
                                            v-if="canClearTaskSearchSelect(field)"
                                            type="button"
                                            :class="[
                                                'field-dropdown-option flex w-full items-center justify-between px-3 py-2 text-left text-sm transition hover:bg-indigo-50',
                                                !form[field.name] ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-gray-700',
                                            ]"
                                            @click="selectTaskSearchOption(field, '')"
                                        >
                                            <span>{{ taskSearchEmptyLabel(field) }}</span>
                                            <Check v-if="!form[field.name]" class="h-4 w-4" :stroke-width="1.8" />
                                        </button>
                                        <button
                                            v-for="option in filteredTaskSearchOptions(field)"
                                            :key="option.id"
                                            type="button"
                                            :class="[
                                                'field-dropdown-option flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm transition hover:bg-indigo-50',
                                                form[field.name] === option.id ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-gray-700',
                                            ]"
                                            @click="selectTaskSearchOption(field, option.id)"
                                        >
                                            <span class="truncate">{{ optionLabel(field, option) }}</span>
                                            <Check v-if="form[field.name] === option.id" class="h-4 w-4 shrink-0" :stroke-width="1.8" />
                                        </button>
                                        <p v-if="!filteredTaskSearchOptions(field).length" class="px-3 py-2 text-sm text-gray-500">Nessun risultato</p>
                                    </div>
                                </div>
                            </div>
                            <AppSelect
                                v-else-if="['select', 'client', 'project', 'service'].includes(field.type)"
                                v-model="form[field.name]"
                                :options="fieldSelectOptions(field)"
                                placeholder="Seleziona"
                                searchable
                            />
                            <div v-else-if="field.type === 'user'" class="mt-2 flex flex-wrap gap-2">
                                <button
                                    v-if="!field.required"
                                    type="button"
                                    :class="personAvatarClass(!form[field.name])"
                                    aria-label="Nessuna persona"
                                    title="Nessuna persona"
                                    @click="form[field.name] = ''"
                                >
                                    <span class="text-xs font-semibold">-</span>
                                </button>
                                <button
                                    v-for="user in users"
                                    :key="`${field.name}-${user.id}`"
                                    type="button"
                                    :class="personAvatarClass(form[field.name] === user.id)"
                                    :aria-pressed="form[field.name] === user.id"
                                    :aria-label="`Seleziona ${user.name || user.email}`"
                                    :title="user.name || user.email"
                                    @click="form[field.name] = user.id"
                                >
                                    <UserAvatar :user="user" size="md" />
                                </button>
                            </div>
                            <div v-else-if="field.type === 'color'" class="mt-2 flex flex-wrap items-center gap-2">
                                <button
                                    v-for="color in projectColors"
                                    :key="`${field.name}-${color}`"
                                    type="button"
                                    :class="['h-8 w-8 rounded-full border-2', form[field.name] === color ? 'border-gray-900 ring-2 ring-gray-300' : 'border-white']"
                                    :style="{ backgroundColor: color }"
                                    :aria-label="`Colore ${color}`"
                                    @click="form[field.name] = color"
                                ></button>
                                <label class="relative inline-flex h-8 w-8 cursor-pointer items-center justify-center overflow-hidden rounded-full border-2 border-white bg-white shadow-sm ring-1 ring-gray-200 transition hover:ring-gray-300" :style="{ backgroundColor: normalizeHexColor(form[field.name]) }">
                                    <span class="sr-only">Scegli colore custom</span>
                                    <input v-model="form[field.name]" type="color" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" />
                                </label>
                                <input v-model="form[field.name]" type="text" class="form-control mt-0 w-28 font-mono text-xs" :required="field.required" />
                            </div>
                            <label v-else-if="field.type === 'checkbox'" class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                <input v-model="form[field.name]" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                                Si
                            </label>
                            <input v-else v-model="form[field.name]" :type="field.type" class="form-control" :required="field.required" @click="openFieldPicker($event, field)" />
                            <div v-if="form.errors[field.name]" class="mt-1 text-sm text-red-600">{{ form.errors[field.name] }}</div>
                        </div>

                        <div v-if="section === 'tasks' && field.name === 'recurring_enabled' && form.recurring_enabled" class="rounded-md border border-gray-100 bg-gray-50/90 p-3 md:col-span-6">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Ogni</label>
                                    <input v-model="form.recurring_interval_value" type="number" min="1" class="form-control" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Unita ricorrenza</label>
                                    <AppSelect v-model="form.recurring_interval_unit" :options="recurrenceUnitOptions" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Modalita ricorrenza</label>
                                    <AppSelect v-model="form.recurring_mode" :options="recurrenceModeOptions" />
                                </div>
                                <div v-if="form.recurring_interval_unit === 'week'">
                                    <label class="block text-sm font-medium text-gray-700">Giorno settimana</label>
                                    <input v-model="form.recurring_weekday" type="number" min="1" max="7" class="form-control" />
                                </div>
                                <div v-if="form.recurring_interval_unit === 'month' && form.recurring_mode === 'fixed'">
                                    <label class="block text-sm font-medium text-gray-700">Giorno mese</label>
                                    <input v-model="form.recurring_month_day" type="number" min="1" max="31" class="form-control" />
                                </div>
                            </div>
                        </div>
                    </template>

                    <div :class="['flex justify-end gap-2 border-t border-gray-100 pt-4', section === 'tasks' ? 'md:col-span-6' : 'md:col-span-3']">
                        <button type="button" class="btn btn-outline" @click="resetForm"><X class="h-4 w-4" :stroke-width="1.7" />Annulla</button>
                        <button type="submit" class="btn btn-primary" :disabled="form.processing">
                            <Save v-if="editing" class="h-4 w-4" :stroke-width="1.7" />
                            <Plus v-else class="h-4 w-4" :stroke-width="1.7" />
                            {{ editing ? 'Salva modifiche' : 'Crea' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div v-if="deleteTarget" class="fixed inset-0 z-[7000] flex items-center justify-center bg-transparent px-4 py-6" @click.self="cancelDelete">
            <div class="w-full max-w-md rounded-md bg-white p-5 shadow-xl">
                <h3 class="text-base font-semibold text-gray-900">{{ section === 'users' ? 'Richiedi archiviazione' : 'Conferma eliminazione' }}</h3>
                <p v-if="section === 'users'" class="mt-2 text-sm text-gray-600">
                    Nessun dato verrà eliminato. La richiesta per <span class="font-medium text-gray-900">{{ deleteTargetName() }}</span> dovrà essere approvata da un Superadmin.
                </p>
                <p v-else class="mt-2 text-sm text-gray-600">
                    Questa azione e' irreversibile: <span class="font-medium text-gray-900">{{ deleteTargetName() }}</span>.
                    Digita <span class="font-mono font-semibold text-gray-900">ELIMINA</span> per confermare.
                </p>
                <textarea v-if="section === 'users'" v-model="archiveReason" rows="4" class="form-control mt-4" placeholder="Motivazione della richiesta"></textarea>
                <input v-else v-model="deleteConfirmText" class="form-control font-mono" placeholder="ELIMINA" autocomplete="off" />
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn btn-outline" @click="cancelDelete">
                        <X class="h-4 w-4" :stroke-width="1.7" />
                        Annulla
                    </button>
                    <button
                        type="button"
                        class="btn bg-red-600 text-white hover:bg-red-500"
                        :disabled="section === 'users' ? archiveReason.trim().length < 10 : deleteConfirmText !== 'ELIMINA'"
                        @click="confirmDelete"
                    >
                        <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                        {{ section === 'users' ? 'Invia richiesta' : 'Elimina' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="archiveReviewTarget" class="fixed inset-0 z-[7100] flex items-center justify-center bg-transparent px-4 py-6" @click.self="archiveReviewTarget = null">
            <div class="w-full max-w-md rounded-md bg-white p-5 shadow-xl">
                <h3 class="text-base font-semibold text-gray-900">{{ archiveReviewDecision === 'approved' ? 'Approva archiviazione' : 'Rifiuta richiesta' }}</h3>
                <p class="mt-2 text-sm text-gray-600">
                    {{ archiveReviewDecision === 'approved' ? 'L’account non potrà più accedere, ma storico e identità resteranno conservati.' : 'La persona riceverà una notifica con l’esito.' }}
                </p>
                <textarea v-model="archiveReviewNote" rows="3" class="form-control mt-4" placeholder="Nota facoltativa"></textarea>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn btn-outline" @click="archiveReviewTarget = null">Annulla</button>
                    <button type="button" :class="['btn', archiveReviewDecision === 'approved' ? 'btn-primary' : 'bg-red-600 text-white hover:bg-red-500']" @click="reviewArchiveRequest">
                        {{ archiveReviewDecision === 'approved' ? 'Approva' : 'Rifiuta' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="restoreTarget" class="fixed inset-0 z-[7000] flex items-center justify-center bg-transparent px-4 py-6" @click.self="cancelRestoreBackup">
            <div class="w-full max-w-md rounded-md bg-white p-5 shadow-xl dark:bg-gray-950">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Conferma ripristino</h3>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                    Questa azione sostituirà i contenuti attuali con il backup del
                    <span class="font-medium text-gray-900 dark:text-white">{{ dateIt(restoreTarget.started_at) }}</span>.
                    Digita <span class="font-mono font-semibold text-gray-900 dark:text-white">RIPRISTINA</span> per confermare.
                </p>
                <input v-model="restoreConfirmText" class="form-control font-mono" placeholder="RIPRISTINA" autocomplete="off" />
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn btn-outline" @click="cancelRestoreBackup">
                        <X class="h-4 w-4" :stroke-width="1.7" />
                        Annulla
                    </button>
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="restoreConfirmText !== 'RIPRISTINA'"
                        @click="confirmRestoreBackup"
                    >
                        <RotateCcw class="h-4 w-4" :stroke-width="1.7" />
                        Ripristina
                    </button>
                </div>
            </div>
        </div>

        <div v-if="section === 'calendar'" class="py-8">
            <div class="mx-auto max-w-[1600px] px-4 sm:px-6 lg:px-8">
                <p v-if="['reconnecting', 'unavailable'].includes(calendarRealtimeState)" role="status" class="mb-3 text-sm text-amber-700">
                    {{ calendarRealtimeState === 'unavailable' ? 'Aggiornamento in tempo reale non disponibile. Ricarica la pagina per riconnetterti.' : 'Riconnessione al calendario in corso...' }}
                </p>
                <p v-if="calendarMoveError" role="alert" class="mb-4 rounded-[var(--radius-sm)] border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ calendarMoveError }}</p>
                <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex items-center justify-between gap-2 sm:justify-start">
                        <button type="button" class="icon-btn" @click="changeMonth(-1)">
                            <span class="sr-only">Mese precedente</span>
                            <ChevronLeft class="h-4 w-4" :stroke-width="1.7" />
                        </button>
                        <div class="min-w-0 text-center text-lg font-bold text-gray-950 sm:min-w-[190px]">
                            {{ monthNames[calendarMonth] }} {{ calendarYear }}
                        </div>
                        <button type="button" class="icon-btn" @click="changeMonth(1)">
                            <span class="sr-only">Mese successivo</span>
                            <ChevronRight class="h-4 w-4" :stroke-width="1.7" />
                        </button>
                    </div>

                    <div class="grid min-w-0 gap-2 sm:grid-cols-2 lg:flex lg:items-center">
                        <div class="min-w-0 lg:w-80">
                            <AppSelect v-model="calendarType" :options="calendarTypeOptions" />
                        </div>
                        <div v-if="!isGuest" ref="calendarPeopleMenu" class="relative z-30 min-w-0 lg:w-64">
                            <button
                                type="button"
                                :class="[
                                    'form-control mt-0 flex h-[38px] items-center justify-between gap-3 text-left',
                                    calendarPeopleMenuOpen ? 'border-indigo-300 ring-4 ring-indigo-500/10' : '',
                                ]"
                                :aria-expanded="calendarPeopleMenuOpen"
                                @click.stop="toggleCalendarPeopleMenu($event)"
                            >
                                <span class="truncate">{{ calendarPeopleFilterLabel }}</span>
                                <ChevronDown :class="['h-4 w-4 shrink-0 text-gray-400 transition', calendarPeopleMenuOpen ? 'rotate-180' : '']" :stroke-width="1.7" />
                            </button>
                            <Teleport to="body">
                                <div v-if="calendarPeopleMenuOpen" class="fixed inset-0 z-[7600] bg-transparent" data-calendar-people-menu @click.self="calendarPeopleMenuOpen = false">
                                    <div
                                        class="app-popover field-dropdown-menu fixed w-80 max-w-[calc(100vw-2rem)] p-3"
                                        :style="calendarPeopleMenuStyle"
                                        @click.stop
                                    >
                                        <label class="mb-3 flex items-center gap-2 text-sm font-medium text-gray-700">
                                            <input v-model="calendarUnassignedOnly" type="checkbox" class="rounded border-gray-300 text-[hsl(var(--primary-app))] focus:ring-[hsl(var(--primary-app))]" @change="calendarUserIds = []" />
                                            Non assegnate
                                        </label>
                                        <div class="people-avatar-picker max-h-64">
                                            <button
                                                v-for="user in users"
                                                :key="`calendar-filter-user-${user.id}`"
                                                type="button"
                                                :class="personAvatarClass(calendarUserIds.includes(user.id))"
                                                :aria-pressed="calendarUserIds.includes(user.id)"
                                                :aria-label="`${calendarUserIds.includes(user.id) ? 'Rimuovi filtro' : 'Filtra per'} ${user.name || user.email}`"
                                                :title="user.name || user.email"
                                                @click="toggleCalendarUserFilter(user.id)"
                                            >
                                                <UserAvatar :user="user" size="md" />
                                            </button>
                                        </div>
                                        <button v-if="calendarUserIds.length || calendarUnassignedOnly" type="button" class="mt-2 text-xs font-semibold text-indigo-600" @click="calendarUserIds = []; calendarUnassignedOnly = false">Azzera filtro</button>
                                    </div>
                                </div>
                            </Teleport>
                        </div>
                        <label class="inline-flex h-[38px] items-center gap-2 rounded-[var(--radius-sm)] border border-white/70 bg-white/58 px-3 text-sm font-medium text-gray-600 shadow-[inset_0_1px_0_rgba(255,255,255,0.62)] backdrop-blur-xl">
                            <input v-model="compactWeekend" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                            Weekend
                        </label>
                    </div>
                </div>

                <div ref="calendarScrollArea" class="surface max-h-[calc(100dvh-210px)] min-h-[620px] overflow-auto" @scroll.passive="handleCalendarScroll">
                    <section v-for="sectionMonth in calendarMonthSections" :key="sectionMonth.key" class="min-w-[840px] border-b border-gray-100 last:border-b-0 lg:min-w-0" :data-current-calendar-month="sectionMonth.delta === 0">
                        <div class="border-b border-gray-100 bg-white px-4 py-3">
                            <h3 class="text-sm font-bold uppercase tracking-wide text-gray-500">{{ sectionMonth.label }}</h3>
                        </div>
                        <div :class="['grid gap-px bg-gray-200/55', compactWeekend ? 'grid-cols-[repeat(5,minmax(0,1fr))_minmax(58px,0.34fr)_minmax(58px,0.34fr)]' : 'grid-cols-7']">
                            <div
                                v-for="(day, index) in dayNames"
                                :key="`${sectionMonth.key}-${day}`"
                                :class="['bg-white px-2 py-3 text-center text-xs font-bold uppercase tracking-wide text-gray-500', compactWeekend && index >= 5 ? 'text-[10px]' : '']"
                            >
                                {{ compactWeekend && index >= 5 ? day.slice(0, 1) : day }}
                            </div>
                        </div>

                        <div :class="['grid gap-px bg-gray-200/55', compactWeekend ? 'grid-cols-[repeat(5,minmax(0,1fr))_minmax(58px,0.34fr)_minmax(58px,0.34fr)]' : 'grid-cols-7']">
                            <div
                                v-for="cell in sectionMonth.cells"
                                :key="`${sectionMonth.key}-${cell.key}`"
                                :data-calendar-date="cell.empty ? null : cell.date"
                                :class="[
                                    'group flex min-h-[170px] flex-col bg-white p-2 transition',
                                    cell.empty ? 'bg-white/70' : '',
                                    calendarHolidays[cell.date] ? 'calendar-holiday-cell' : '',
                                    calendarDropDate === cell.date && !calendarHolidays[cell.date] ? 'bg-indigo-50/80' : '',
                                    calendarDraggedTask && !cell.empty && !calendarHolidays[cell.date] ? 'outline outline-1 outline-transparent transition hover:outline-indigo-200' : '',
                                    compactWeekend && cell.weekend ? 'min-h-[170px] px-1' : '',
                                ]"
                                :style="calendarDayStyle(sectionMonth, cell)"
                                @dragover.prevent="hoverCalendarTaskDrop($event)"
                                @drop.prevent.stop="moveCalendarTask($event)"
                            >
                                <template v-if="!cell.empty">
                                    <div :class="compactWeekend && cell.weekend ? '' : 'min-h-[84px]'">
                                    <div class="mb-2 flex items-center justify-between">
                                        <span class="flex min-w-0 items-center gap-1.5" :title="calendarHolidays[cell.date] || undefined">
                                            <span :class="['text-sm font-semibold', cell.today ? 'inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-indigo-600 px-1 text-white' : 'text-gray-500']">{{ cell.day }}</span>
                                            <span v-if="cell.outsideMonth" class="text-[10px] font-medium uppercase text-gray-400">{{ cell.monthLabel }}</span>
                                            <span v-if="calendarHolidays[cell.date]" class="truncate text-[10px] font-medium text-gray-500">{{ calendarHolidays[cell.date] }}</span>
                                        </span>
                                        <div class="flex shrink-0 items-center gap-1">
                                        <div v-if="!isGuest && !calendarHolidays[cell.date] && !(compactWeekend && cell.weekend)" class="relative" data-calendar-create-menu>
                                            <button
                                                type="button"
                                                class="rounded-xl bg-white/58 px-2 py-1 text-[11px] font-semibold text-gray-400 opacity-0 shadow-[inset_0_1px_0_rgba(255,255,255,0.6)] transition hover:bg-indigo-50/90 hover:text-indigo-600 group-hover:opacity-100"
                                                :aria-expanded="calendarCreateDate === cell.date"
                                                @click.stop="openCalendarCreateMenu(cell.date, $event)"
                                            >
                                                + crea
                                            </button>
                                            <Teleport to="body">
                                            <div
                                                v-if="calendarCreateDate === cell.date"
                                                data-calendar-create-menu
                                                :style="calendarCreateMenuStyle"
                                                class="app-popover fixed z-[7600] w-44 overflow-auto rounded-2xl border border-white bg-white p-1 shadow-[0_20px_55px_rgba(28,42,73,0.16)]"
                                                @click.stop
                                            >
                                                <button
                                                    type="button"
                                                    class="flex w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left text-sm font-medium text-gray-700 hover:bg-indigo-50/80"
                                                    @click.stop="openCalendarTaskCreate('project', cell.date)"
                                                >
                                                    <span class="h-2 w-2 rounded-full bg-blue-500"></span>
                                                    Task
                                                </button>
                                                <button
                                                    type="button"
                                                    class="flex w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left text-sm font-medium text-gray-700 hover:bg-amber-50/80"
                                                    @click.stop="openCalendarTaskCreate('ongoing', cell.date)"
                                                >
                                                    <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                                                    Continuativa
                                                </button>
                                                <button
                                                    type="button"
                                                    class="flex w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left text-sm font-medium text-gray-700 hover:bg-violet-50/80"
                                                    @click.stop="openCalendarTaskCreate('meeting', cell.date)"
                                                >
                                                    <span class="h-2 w-2 rounded-full bg-violet-500"></span>
                                                    Meeting
                                                </button>
                                            </div>
                                            </Teleport>
                                        </div>
                                        <span v-if="!calendarHolidays[cell.date] && calendarPresenceForDay(cell.date)" class="inline-flex items-center gap-1 text-[11px] font-medium text-gray-500" :title="`${calendarPresenceForDay(cell.date).present} persone presenti`">
                                            <Users class="h-3.5 w-3.5" />{{ calendarPresenceForDay(cell.date).present }}
                                        </span>
                                        </div>
                                    </div>
                                    <div v-if="calendarAttendanceForDay(cell.date).length" class="mb-2 flex max-h-12 flex-wrap gap-1 overflow-hidden">
                                        <span v-for="event in calendarAttendanceForDay(cell.date).slice(0, compactWeekend && cell.weekend ? 2 : 4)" :key="`${event.id}-${event.user_id}-${event.date}`" :class="['max-w-full truncate rounded-[var(--radius-sm)] px-1.5 py-0.5 text-[10px] font-semibold', attendanceEventMeta[event.type]?.[1] || attendanceEventMeta.other[1]]" :title="`${event.user_name}: ${attendanceEventLabel(event)}${event.time ? ` ${event.time}` : ''}`">
                                            {{ !isGuest ? `${event.user_name} · ` : '' }}{{ attendanceEventLabel(event) }}{{ event.time ? ` ${event.time}` : '' }}
                                        </span>
                                        <span v-if="calendarAttendanceForDay(cell.date).length > (compactWeekend && cell.weekend ? 2 : 4)" class="text-[10px] text-gray-500">+{{ calendarAttendanceForDay(cell.date).length - (compactWeekend && cell.weekend ? 2 : 4) }}</span>
                                    </div>
                                    </div>

                                    <div v-if="compactWeekend && cell.weekend" class="flex flex-wrap justify-center gap-1 pt-1">
                                        <button
                                            v-for="task in cell.tasks"
                                            :key="task.id"
                                            type="button"
                                            class="h-3 w-3 rounded-full ring-2 ring-white/85 transition hover:scale-125 focus:outline-none focus:ring-indigo-300"
                                            :style="{ backgroundColor: priorityColor(task.priority) }"
                                            @click="openCalendarTask(task)"
                                        />
                                    </div>

                                    <div v-else class="flex flex-1 flex-col space-y-1.5">
                                        <template v-for="task in visibleCalendarTasks(cell)" :key="task.id">
                                        <div v-if="task.placeholder" class="h-[47px] shrink-0" aria-hidden="true" />
                                        <div
                                            v-else
                                            :class="[
                                                'group/task relative h-[47px] shrink-0 cursor-grab overflow-hidden border px-2 py-1.5 text-xs shadow-[inset_0_1px_0_rgba(255,255,255,0.68)] backdrop-blur-xl transition hover:border-indigo-300 hover:shadow-md active:cursor-grabbing',
                                                taskTypeClass(task.task_type),
                                                taskSpanClass(task),
                                                calendarTaskRenderClass(cell, task),
                                                task.status === 'done' ? 'opacity-55 hover:opacity-80' : '',
                                                calendarDraggedTask?.id === task.id ? 'opacity-50' : '',
                                            ]"
                                            :style="calendarTaskBarStyle(sectionMonth, cell, task)"
                                            role="link"
                                            tabindex="0"
                                            :draggable="!task.google_event_id && !task.teamleader_meeting_id"
                                            :title="task.title"
                                            @click="openCalendarTask(task)"
                                            @keydown.enter.prevent="openCalendarTask(task)"
                                            @dragstart="startCalendarDrag(task, $event)"
                                            @dragend="endCalendarDrag"
                                        >
                                            <div class="flex items-start">
                                                <button
                                                    type="button"
                                                    :class="['status-action-button absolute left-2 top-2 h-3.5 w-3.5 shrink-0 -translate-x-5 rounded-md border opacity-0 shadow-[inset_0_1px_0_rgba(255,255,255,0.65)] transition duration-200 group-hover/task:translate-x-0 group-hover/task:opacity-100 group-focus/task:translate-x-0 group-focus/task:opacity-100', task.status === 'done' ? 'border-emerald-500 bg-emerald-500' : blockedDependencyCount(task) ? 'cursor-not-allowed border-amber-200 bg-amber-50' : 'border-gray-300 bg-white/78 hover:border-indigo-400']"
                                                    :title="task.status === 'done' ? 'Riapri task' : (blockedDependencyCount(task) ? 'Task bloccata da dipendenze' : 'Completa task')"
                                                    :disabled="task.status !== 'done' && blockedDependencyCount(task) > 0"
                                                    @click.stop="toggleTaskDone(task)"
                                                >
                                                    <Check v-if="task.status === 'done'" class="h-full w-full p-[2px] text-white" :stroke-width="2.2" />
                                                    <span class="sr-only">{{ task.status === 'done' ? 'Riapri task' : 'Completa task' }}</span>
                                                </button>
                                                <div class="min-w-0 flex-1 transition-transform duration-200 group-hover/task:translate-x-5 group-focus/task:translate-x-5">
                                                    <div class="flex items-center gap-1">
                                                        <span class="h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: priorityColor(task.priority) }"></span>
                                                        <span v-if="(task.task_type || 'task') === 'meeting' && task.due_time" class="shrink-0 text-[10px] text-gray-500">{{ String(task.due_time).slice(0, 5) }}</span>
                                                        <span :class="['truncate font-medium', task.status === 'done' ? 'line-through opacity-60' : '']">{{ task.title }}</span>
                                                    </div>
                                                    <div class="mt-0.5 flex items-center justify-between gap-2 text-[10px] text-gray-500">
                                                        <span v-if="['ongoing', 'meeting'].includes(task.task_type)" class="truncate uppercase" :title="[task.client_name, task.service_name].filter(Boolean).join(' · ')">{{ [task.client_name, task.service_name].filter(Boolean).join(' · ') || taskTypeLabel(task.task_type) }}</span>
                                                        <span v-else class="truncate uppercase">{{ task.project_name || task.service_name || taskTypeLabel(task.task_type) }}</span>
                                                        <span class="inline-flex shrink-0 items-center gap-1 font-semibold text-gray-500">
                                                            <span v-if="calendarPreviewAssignees(task).length" class="relative -top-0.5 inline-flex shrink-0 items-center pl-1" :title="calendarPreviewAssignees(task).map((user) => user.name || user.email).join(', ')">
                                                                <UserAvatar v-for="user in calendarPreviewAssignees(task).slice(0, 3)" :key="`${task.id}-assignee-${user.id}`" :user="user" size="xs" class="-ml-1 !h-5 !w-5 !text-[8px] ring-1 ring-white" />
                                                                <span v-if="calendarPreviewAssignees(task).length > 3" class="ml-0.5 text-[9px]">+{{ calendarPreviewAssignees(task).length - 3 }}</span>
                                                            </span>
                                                            <span v-if="blockedDependencyCount(task)" class="inline-flex h-3 w-3 items-center justify-center text-rose-700" :title="`Task bloccata da ${blockedDependencyCount(task)} dipendenze`">
                                                                <GitBranch class="h-3 w-3" :stroke-width="2" />
                                                            </span>
                                                            <span v-if="task.subtask_count" class="inline-flex items-center gap-1">
                                                                <span>{{ task.subtask_count }}</span>
                                                                <svg class="h-3 w-3 fill-current" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                                    <path :d="subtaskIconPath" />
                                                                </svg>
                                                            </span>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        </template>
                                        <button
                                            v-if="hiddenCalendarTaskCount(cell) && !isCalendarDayExpanded(cell.date)"
                                            type="button"
                                            class="mt-auto self-start rounded-lg px-2 py-1 text-left text-[11px] font-semibold text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-600"
                                            @click.stop="expandCalendarDay(cell.date)"
                                        >
                                            altri {{ hiddenCalendarTaskCount(cell) }}
                                        </button>
                                        <button
                                            v-else-if="hiddenCalendarTaskCount(cell) && isCalendarDayExpanded(cell.date)"
                                            type="button"
                                            class="mt-auto self-start rounded-lg px-2 py-1 text-left text-[11px] font-semibold text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-600"
                                            @click.stop="collapseCalendarDay(cell.date)"
                                        >
                                            mostra di meno
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </section>
                </div>

                <div v-if="!rows.length" class="mt-4 rounded-md border border-dashed border-gray-300 bg-white px-5 py-8 text-center text-sm text-gray-500">
                    Nessuna attivita con scadenza. Usa la pagina Task per creare la prima attivita e vederla comparire nel calendario.
                </div>
                <div v-else class="mt-3 flex flex-wrap gap-4 text-xs text-gray-500">
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-red-600"></span>Urgente</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-orange-500"></span>Alta</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Media</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Bassa</span>
                </div>
            </div>

            <Transition name="calendar-task-drawer">
                <div v-if="calendarTaskPanelOpen" class="fixed inset-0 z-[5200] bg-gray-950/20 backdrop-blur-[2px]" @click.self="closeCalendarTaskPanel">
                <aside class="calendar-task-drawer-panel absolute right-0 top-0 flex h-full w-full max-w-3xl flex-col border-l border-white/80 bg-white shadow-2xl sm:w-[62vw]">
                    <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4">
                        <div class="min-w-0">
                            <button
                                v-if="calendarTaskParentStack.length"
                                type="button"
                                class="mb-2 inline-flex items-center gap-1 text-sm font-semibold text-gray-500 transition hover:text-[hsl(var(--primary-app))]"
                                @click="returnToCalendarParentTask"
                            >
                                <ChevronLeft class="h-4 w-4" :stroke-width="1.7" />
                                Torna alla task genitore
                            </button>
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: priorityColor(calendarTaskForm.priority) }"></span>
                                <h3 class="truncate text-lg font-bold text-gray-950">{{ calendarTaskPanelMode === 'create' ? 'Nuova task' : 'Modifica task' }}</h3>
                            </div>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ calendarTaskForm.id ? 'Le modifiche si salvano automaticamente.' : 'Inserisci un titolo: la task verrà creata automaticamente.' }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span v-if="calendarTaskAutosaveState === 'error'" role="alert" class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                                {{ calendarTaskAutosaveError || 'Errore' }}
                            </span>
                            <button
                                v-if="calendarTaskForm.id"
                                type="button"
                                :class="['btn btn-outline status-action-button', calendarTaskStatusPulse ? 'status-action-pulse' : '', calendarTaskForm.status !== 'done' && blockedDependencyCount(calendarTaskPanel) ? 'cursor-not-allowed opacity-60' : '']"
                                :disabled="calendarTaskForm.status !== 'done' && blockedDependencyCount(calendarTaskPanel) > 0"
                                @click="toggleCalendarTaskComplete"
                            >
                                <Check class="h-4 w-4" :stroke-width="1.7" />
                                {{ calendarTaskForm.status === 'done' ? 'Riapri' : 'Completa' }}
                            </button>
                            <button
                                v-if="calendarTaskForm.id"
                                type="button"
                                class="icon-btn h-10 w-10"
                                data-calendar-task-actions-menu
                                title="Azioni task"
                                @click.stop="toggleCalendarTaskActionMenu($event)"
                            >
                                <MoreHorizontal class="h-5 w-5" :stroke-width="1.8" />
                            </button>
                            <Teleport to="body">
                                <div v-if="calendarTaskActionMenuOpen" class="fixed inset-0 z-[7600] bg-transparent" data-calendar-task-actions-menu @click.self="calendarTaskActionMenuOpen = false">
                                    <div class="app-popover field-dropdown-menu fixed w-56 p-2" :style="calendarTaskActionMenuStyle" @click.stop>
                                        <button type="button" class="field-dropdown-option flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-medium text-gray-700 hover:bg-gray-50" @click="copyCalendarTaskLink">
                                            <Copy class="h-4 w-4" :stroke-width="1.7" />
                                            Copia link
                                        </button>
                                        <button type="button" class="field-dropdown-option flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-medium text-gray-700 hover:bg-gray-50" @click="duplicateCalendarTask">
                                            <Copy class="h-4 w-4" :stroke-width="1.7" />
                                            Duplica
                                        </button>
                                        <button type="button" class="field-dropdown-option flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-medium text-gray-700 hover:bg-gray-50" @click="printCalendarTask">
                                            <Printer class="h-4 w-4" :stroke-width="1.7" />
                                            Stampa
                                        </button>
                                        <button v-if="canDeleteRow(calendarTaskPanel)" type="button" class="field-dropdown-option flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-semibold text-red-600 hover:bg-red-50" @click="removeCalendarTask">
                                            <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                            Elimina
                                        </button>
                                    </div>
                                </div>
                            </Teleport>
                            <button type="button" class="icon-btn" @click="closeCalendarTaskPanel">
                                <X class="h-4 w-4" :stroke-width="1.8" />
                            </button>
                        </div>
                    </div>

                    <div ref="calendarTaskDrawerBody" class="flex-1 overflow-y-auto px-5 py-5">
                        <div class="space-y-5">
                            <SyncedMeetingDetails v-if="calendarTaskPanel?.google_event_id || calendarTaskPanel?.teamleader_meeting_id" :key="calendarTaskPanel.id" :task="calendarTaskPanel" :users="users" :clients="clients" :services="services" />
                            <template v-else>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Titolo</label>
                                <input v-model="calendarTaskForm.title" class="form-control" required @input="saveCalendarTaskInline()" />
                                <div v-if="calendarTaskForm.errors.title" class="mt-1 text-sm text-red-600">{{ calendarTaskForm.errors.title }}</div>
                            </div>

                            <div class="grid gap-2 sm:grid-cols-3">
                                <button
                                    v-for="option in taskEditTypeOptions"
                                    :key="option.value"
                                    type="button"
                                    :class="[
                                        'rounded-[var(--radius-sm)] border px-3 py-2 text-left text-sm font-semibold transition',
                                        calendarTaskTypeButtonClass(option.value),
                                    ]"
                                    @click="setCalendarTaskType(option.value)"
                                >
                                    {{ option.label }}
                                </button>
                            </div>

                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Stato</label>
                                    <AppSelect v-model="calendarTaskForm.status" :options="taskStatusOptions.filter((option) => option.value !== 'all')" @change="setCalendarTaskStatusFromSelect" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Priorità</label>
                                    <AppSelect v-model="calendarTaskForm.priority" :options="taskPriorityOptions.filter((option) => option.value !== 'all')" @change="saveCalendarTaskInline(0)" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Inizio</label>
                                    <AppDateInput v-model="calendarTaskForm.start_date" :blocked-ranges="taskHolidayRanges" @change="saveCalendarTaskInline(0)" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Scadenza</label>
                                    <AppDateInput v-model="calendarTaskForm.due_date" :blocked-ranges="taskHolidayRanges" @change="saveCalendarTaskInline(0)" />
                                </div>
                                <div v-if="calendarTaskForm.task_type === 'meeting'">
                                    <label class="block text-sm font-medium text-gray-700">Ora</label>
                                    <AppTimeInput v-model="calendarTaskForm.due_time" @change="saveCalendarTaskInline(0)" />
                                </div>
                                <div v-if="calendarTaskForm.task_type === 'meeting'">
                                    <label class="block text-sm font-medium text-gray-700">Luogo / link</label>
                                    <input v-model="calendarTaskForm.location" class="form-control" placeholder="Sala riunioni o link meeting" @input="saveCalendarTaskInline()" />
                                </div>
                                <div v-if="['project', 'task'].includes(calendarTaskForm.task_type)">
                                    <label class="block text-sm font-medium text-gray-700">Progetto *</label>
                                    <AppSelect v-model="calendarTaskForm.project_id" :options="namedOptions(projects)" searchable @change="saveCalendarTaskInline(0)" />
                                    <div v-if="calendarTaskForm.errors.project_id" class="mt-1 text-sm text-red-600">{{ calendarTaskForm.errors.project_id }}</div>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Cliente</label>
                                    <ClientSelect v-model="calendarTaskForm.client_id" :clients="clients" @change="saveCalendarTaskInline(0)" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Servizio</label>
                                    <AppSelect v-model="calendarTaskForm.service_id" :options="namedOptions(services, { value: '', label: 'Nessun servizio' })" searchable @change="saveCalendarTaskInline(0)" />
                                </div>
                            </div>

                            <div v-if="calendarTaskForm.task_type !== 'meeting'" class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/80 p-4">
                                <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                                    <input v-model="calendarTaskForm.recurring_enabled" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" @change="saveCalendarTaskInline(0)" />
                                    Ricorrente
                                </label>
                                <div v-if="calendarTaskForm.recurring_enabled" class="mt-3 grid gap-3 md:grid-cols-2">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500">Ogni</label>
                                        <input v-model="calendarTaskForm.recurring_interval_value" type="number" min="1" class="form-control" @input="saveCalendarTaskInline()" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500">Unità</label>
                                        <AppSelect v-model="calendarTaskForm.recurring_interval_unit" :options="recurrenceUnitOptions" @change="saveCalendarTaskInline(0)" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500">Modalità</label>
                                        <AppSelect v-model="calendarTaskForm.recurring_mode" :options="recurrenceModeOptions" @change="saveCalendarTaskInline(0)" />
                                    </div>
                                    <div v-if="calendarTaskForm.recurring_interval_unit === 'week'">
                                        <label class="block text-xs font-medium text-gray-500">Giorno settimana</label>
                                        <input v-model="calendarTaskForm.recurring_weekday" type="number" min="1" max="7" class="form-control" @input="saveCalendarTaskInline()" />
                                    </div>
                                    <div v-if="calendarTaskForm.recurring_interval_unit === 'month' && calendarTaskForm.recurring_mode === 'fixed'">
                                        <label class="block text-xs font-medium text-gray-500">Giorno mese</label>
                                        <input v-model="calendarTaskForm.recurring_month_day" type="number" min="1" max="31" class="form-control" @input="saveCalendarTaskInline()" />
                                    </div>
                                </div>
                            </div>

                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <div class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">{{ calendarTaskForm.task_type === 'meeting' ? 'Partecipanti' : 'Assegnatari' }}</div>
                                    <div class="people-avatar-picker max-h-36">
                                        <button
                                            v-for="user in users"
                                            :key="`calendar-assignee-${user.id}`"
                                            type="button"
                                            :class="personAvatarClass((calendarTaskForm.assignee_ids || []).includes(user.id))"
                                            :aria-pressed="(calendarTaskForm.assignee_ids || []).includes(user.id)"
                                            :title="user.name || user.email"
                                            @click="toggleCalendarTaskPerson('assignee_ids', user.id)"
                                        >
                                            <UserAvatar :user="user" size="md" />
                                        </button>
                                        <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                    </div>
                                    <p class="mt-2 text-xs text-gray-400">{{ calendarTaskPeopleLabel('assignee_ids') }}</p>
                                </div>
                                <div>
                                    <div class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">Follower</div>
                                    <div class="people-avatar-picker max-h-36">
                                        <button
                                            v-for="user in users"
                                            :key="`calendar-follower-${user.id}`"
                                            type="button"
                                            :class="personAvatarClass((calendarTaskForm.follower_ids || []).includes(user.id))"
                                            :aria-pressed="(calendarTaskForm.follower_ids || []).includes(user.id)"
                                            :title="user.name || user.email"
                                            @click="toggleCalendarTaskPerson('follower_ids', user.id)"
                                        >
                                            <UserAvatar :user="user" size="md" />
                                        </button>
                                        <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                    </div>
                                    <p class="mt-2 text-xs text-gray-400">{{ calendarTaskPeopleLabel('follower_ids') }}</p>
                                </div>
                            </div>

                            <section v-if="calendarTaskForm.id" class="content-card rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/70 p-4">
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <div>
                                        <h4 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Dipendenze</h4>
                                        <p class="mt-1 text-xs text-gray-500">Questa task resta bloccata finché le dipendenze non sono completate.</p>
                                    </div>
                                    <span
                                        v-if="blockedDependencyCount(calendarTaskPanel)"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-rose-50 text-rose-700 ring-1 ring-rose-100"
                                        title="Task bloccata"
                                    >
                                        <GitBranch class="h-4 w-4" :stroke-width="1.8" />
                                    </span>
                                </div>
                                <div class="grid gap-2 md:grid-cols-[170px_minmax(0,1fr)]">
                                    <AppSelect
                                        v-model="calendarDependencyDirection"
                                        :options="taskDependencyDirectionOptions"
                                        placeholder="Tipo relazione"
                                    />
                                    <AppSelect
                                        v-model="calendarDependencyToAdd"
                                        :options="taskDependencySelectOptions(calendarTaskForm.id)"
                                        :placeholder="calendarDependencyDirection === 'blocks' ? 'Scegli task bloccata' : 'Scegli task bloccante'"
                                        searchable
                                        @change="addCalendarTaskDependency"
                                    />
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <span
                                        v-for="dependency in selectedCalendarDependencies()"
                                        :key="`calendar-dependency-${dependency.id}`"
                                        :class="['inline-flex max-w-full items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', dependency.status === 'done' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700']"
                                    >
                                        <span class="truncate">{{ dependency.title }}</span>
                                        <button type="button" class="text-current opacity-60 transition hover:opacity-100" title="Rimuovi dipendenza" @click="removeCalendarTaskDependency(dependency.id)">
                                            <X class="h-3.5 w-3.5" :stroke-width="1.8" />
                                        </button>
                                    </span>
                                    <span v-if="!selectedCalendarDependencies().length" class="text-xs text-gray-500">Nessuna dipendenza.</span>
                                </div>
                                <div v-if="selectedCalendarDependents().length" class="mt-3 border-t border-gray-100 pt-3">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Blocca</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span
                                            v-for="dependent in selectedCalendarDependents()"
                                            :key="`calendar-dependent-${dependent.id}`"
                                            :class="['inline-flex max-w-full items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', dependent.status === 'done' ? 'bg-emerald-50 text-emerald-700' : 'bg-white text-gray-600']"
                                        >
                                            <span class="truncate">{{ dependent.title }}</span>
                                            <button type="button" class="text-current opacity-60 transition hover:opacity-100" title="Rimuovi relazione" @click="removeCalendarTaskDependent(dependent.id)">
                                                <X class="h-3.5 w-3.5" :stroke-width="1.8" />
                                            </button>
                                        </span>
                                    </div>
                                </div>
                                <div v-if="calendarTaskForm.errors.dependencies || calendarTaskForm.errors.status" class="mt-2 text-sm text-red-600">
                                    {{ calendarTaskForm.errors.dependencies || calendarTaskForm.errors.status }}
                                </div>
                            </section>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Descrizione</label>
                                <div class="mt-1 overflow-hidden rounded-[var(--radius-sm)] border border-gray-200 bg-white/90 shadow-inner">
                                    <div class="flex flex-wrap items-center gap-1 border-b border-gray-100 bg-gray-50/80 p-2">
                                        <button type="button" class="icon-btn h-8 w-8" title="Grassetto" @click="runCalendarTaskEditorCommand('bold')">
                                            <Bold class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Corsivo" @click="runCalendarTaskEditorCommand('italic')">
                                            <Italic class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Sottolineato" @click="runCalendarTaskEditorCommand('underline')">
                                            <Underline class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <ClearFormattingButton class="icon-btn h-8 w-8" :editor="() => calendarTaskDescriptionEditor" />
                                        <span class="mx-1 h-5 w-px bg-gray-200"></span>
                                        <button type="button" class="icon-btn h-8 w-8" title="Titolo" @click="runCalendarTaskEditorCommand('formatBlock', 'h3')">
                                            <Heading3 class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Elenco puntato" @click="runCalendarTaskEditorCommand('insertUnorderedList')">
                                            <List class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Elenco numerato" @click="runCalendarTaskEditorCommand('insertOrderedList')">
                                            <ListOrdered class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Citazione" @click="runCalendarTaskEditorCommand('formatBlock', 'blockquote')">
                                            <Quote class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                        <button type="button" class="icon-btn h-8 w-8" title="Link" @click="addCalendarTaskEditorLink">
                                            <Link2 class="h-4 w-4" :stroke-width="1.7" />
                                        </button>
                                    </div>
                                    <div
                                        ref="calendarTaskDescriptionEditor"
                                        v-description-links
                                        class="min-h-[150px] px-4 py-3 text-sm leading-6 text-gray-800 outline-none empty:before:text-gray-400 empty:before:content-[attr(data-placeholder)]"
                                        contenteditable="true"
                                        data-placeholder="Aggiungi una descrizione..."
                                        @input="updateCalendarTaskDescriptionFromEditor"
                                        @blur="updateCalendarTaskDescriptionFromEditor"
                                    ></div>
                                </div>
                            </div>

                            </template>
                            <div v-if="!calendarTaskForm.id" class="content-card rounded-[var(--radius-sm)] border border-dashed border-indigo-200 bg-indigo-50/60 p-4 text-sm text-indigo-700">
                                Completa almeno il titolo per creare la task. Dopo la creazione potrai aggiungere sottoattività e commenti.
                            </div>

                            <section v-if="calendarTaskForm.id && !isCalendarSubtaskPanel()" class="content-card rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/70 p-4">
                                <div class="mb-4 flex items-center justify-between gap-3">
                                    <h4 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Sottoattività</h4>
                                    <span class="text-xs text-gray-400">{{ calendarPanelSubtasks().length }} elementi</span>
                                </div>
                                <form class="mb-4 grid items-center gap-x-2 gap-y-2 md:grid-cols-[minmax(0,1fr)_48px_72px_auto]" data-calendar-subtask-create-assignees @submit.prevent="addCalendarSubtask">
                                    <input v-model="calendarSubtaskForm.title" class="subtask-line-control font-medium" placeholder="Nuova sottoattività..." required />
                                    <div class="relative" data-calendar-subtask-create-assignees>
                                        <button type="button" class="subtask-line-people justify-end" @click.stop="toggleCalendarCreateSubtaskAssigneeMenu($event)">
                                            <span v-if="calendarCreateSubtaskAssignees().length" class="flex min-w-0 items-center -space-x-2">
                                                <UserAvatar v-for="user in calendarCreateSubtaskAssignees().slice(0, 4)" :key="`calendar-new-subtask-assignee-${user.id}`" :user="user" size="xs" class="ring-2 ring-white" />
                                                <span v-if="calendarCreateSubtaskAssignees().length > 4" class="ml-3 text-xs font-semibold text-gray-500">+{{ calendarCreateSubtaskAssignees().length - 4 }}</span>
                                            </span>
                                            <span v-else class="subtask-line-token">
                                                <UserRound class="h-4 w-4" :stroke-width="1.7" />
                                            </span>
                                        </button>
                                        <Teleport to="body">
                                            <div v-if="calendarSubtaskCreateAssigneeMenuOpen" class="pointer-events-none fixed inset-0 z-[7600] bg-transparent" data-calendar-subtask-create-assignees>
                                                <div class="app-popover field-dropdown-menu pointer-events-auto fixed w-72 p-3" :style="calendarSubtaskCreateAssigneeMenuStyle" @click.stop>
                                                    <div class="people-avatar-picker max-h-56">
                                                        <button
                                                            v-for="user in users"
                                                            :key="`calendar-new-subtask-person-${user.id}`"
                                                            type="button"
                                                            :class="personAvatarClass(calendarCreateSubtaskAssigneeIds.includes(user.id))"
                                                            :aria-pressed="calendarCreateSubtaskAssigneeIds.includes(user.id)"
                                                            :aria-label="`${calendarCreateSubtaskAssigneeIds.includes(user.id) ? 'Rimuovi' : 'Assegna'} ${user.name || user.email}`"
                                                            @click="toggleCalendarCreateSubtaskAssignee(user.id)"
                                                        >
                                                            <UserAvatar :user="user" size="md" />
                                                        </button>
                                                    </div>
                                                    <p v-if="!users?.length" class="text-sm text-gray-500">Nessun utente disponibile.</p>
                                                </div>
                                            </div>
                                        </Teleport>
                                    </div>
                                    <div class="relative flex items-center justify-end">
                                        <AppDateInput
                                            v-model="calendarSubtaskForm.due_date"
                                            :blocked-ranges="taskHolidayRanges"
                                            variant="token"
                                            :label="shortDateIt(calendarSubtaskForm.due_date)"
                                            placeholder="Scadenza"
                                        />
                                    </div>
                                    <button type="submit" class="btn btn-primary justify-center px-4" :disabled="calendarSubtaskForm.processing">
                                        <Plus class="h-4 w-4" :stroke-width="1.7" />
                                    </button>
                                </form>
                                <div class="space-y-2">
                                    <div
                                        v-for="subtask in calendarPanelSubtasks()"
                                        :key="subtask.id"
                                        draggable="true"
                                        :class="[
                                            'subtask-line md:grid-cols-[68px_minmax(0,1fr)_96px_72px_auto]',
                                            calendarSubtaskAssigneeMenuOpen === subtask.id ? 'z-[6600]' : 'z-0',
                                            calendarDraggedSubtaskId === subtask.id ? 'is-dragging' : '',
                                            calendarSubtaskDropTarget === subtask.id && calendarSubtaskDropPlacement === 'before' ? 'drop-before' : '',
                                            calendarSubtaskDropTarget === subtask.id && calendarSubtaskDropPlacement === 'after' ? 'drop-after' : '',
                                        ]"
                                        @dragstart="startCalendarSubtaskDrag(subtask)"
                                        @dragover.prevent="dragOverCalendarSubtask(subtask, $event)"
                                        @drop.prevent="dropCalendarSubtask(subtask)"
                                        @dragend="endCalendarSubtaskDrag"
                                    >
                                        <div class="flex items-center gap-1">
                                            <button type="button" class="inline-flex h-9 w-6 cursor-grab items-center justify-center text-gray-300 transition hover:text-gray-500 active:cursor-grabbing" title="Sposta sottoattività">
                                                <GripVertical class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button
                                                type="button"
                                                :class="['icon-btn status-action-button h-9 w-9', calendarSubtaskStatusPulse === subtask.id ? 'status-action-pulse' : '']"
                                                :title="(calendarSubtaskDrafts[subtask.id]?.status || subtask.status) === 'done' ? 'Riapri sottoattività' : 'Completa sottoattività'"
                                                @click="setCalendarSubtaskStatus(subtask, (calendarSubtaskDrafts[subtask.id]?.status || subtask.status) !== 'done')"
                                            >
                                                <RotateCcw v-if="(calendarSubtaskDrafts[subtask.id]?.status || subtask.status) === 'done'" class="h-4 w-4" :stroke-width="1.7" />
                                                <Check v-else class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                        </div>
                                        <div class="min-w-0">
                                            <input
                                                v-if="calendarSubtaskDrafts[subtask.id]"
                                                v-model="calendarSubtaskDrafts[subtask.id].title"
                                                :class="['subtask-line-control font-medium', (calendarSubtaskDrafts[subtask.id]?.status || subtask.status) === 'done' ? 'text-gray-400 line-through' : '']"
                                                placeholder="Titolo sottoattività"
                                                @input="saveCalendarSubtaskInline(subtask)"
                                            />
                                        </div>
                                        <div v-if="calendarSubtaskDrafts[subtask.id]" class="relative" :data-calendar-subtask-assignees="subtask.id">
                                            <button type="button" class="subtask-line-people justify-end" @click.stop="toggleCalendarSubtaskAssigneeMenu(subtask.id, $event)">
                                                <span v-if="calendarSubtaskAssignees(subtask.id).length" class="flex min-w-0 items-center -space-x-2">
                                                    <UserAvatar v-for="user in calendarSubtaskAssignees(subtask.id).slice(0, 4)" :key="`calendar-subtask-assignee-${subtask.id}-${user.id}`" :user="user" size="xs" class="ring-2 ring-white" />
                                                    <span v-if="calendarSubtaskAssignees(subtask.id).length > 4" class="ml-3 text-xs font-semibold text-gray-500">+{{ calendarSubtaskAssignees(subtask.id).length - 4 }}</span>
                                                </span>
                                                <span v-else class="subtask-line-token">
                                                    <UserRound class="h-4 w-4" :stroke-width="1.7" />
                                                </span>
                                            </button>
                                            <Teleport to="body">
                                                <div
                                                    v-if="calendarSubtaskAssigneeMenuOpen === subtask.id"
                                                    class="fixed inset-0 z-[7600] bg-transparent"
                                                    :data-calendar-subtask-assignees="subtask.id"
                                                    @click.self="calendarSubtaskAssigneeMenuOpen = null"
                                                >
                                                    <div class="app-popover field-dropdown-menu fixed w-72 p-3" :style="calendarSubtaskAssigneeMenuStyle" @click.stop>
                                                        <div class="people-avatar-picker max-h-56">
                                                            <button
                                                                v-for="user in users"
                                                                :key="`calendar-subtask-person-${subtask.id}-${user.id}`"
                                                                type="button"
                                                                :class="personAvatarClass((calendarSubtaskDrafts[subtask.id].assignee_ids || []).includes(user.id))"
                                                                :aria-pressed="(calendarSubtaskDrafts[subtask.id].assignee_ids || []).includes(user.id)"
                                                                :aria-label="`${(calendarSubtaskDrafts[subtask.id].assignee_ids || []).includes(user.id) ? 'Rimuovi' : 'Assegna'} ${user.name || user.email}`"
                                                                @click="toggleCalendarSubtaskAssignee(subtask, user.id)"
                                                            >
                                                                <UserAvatar :user="user" size="md" />
                                                            </button>
                                                        </div>
                                                        <p v-if="!users?.length" class="text-sm text-gray-500">Nessun utente disponibile.</p>
                                                    </div>
                                                </div>
                                            </Teleport>
                                        </div>
                                        <div v-if="calendarSubtaskDrafts[subtask.id]" class="relative flex items-center justify-end">
                                            <AppDateInput
                                                v-model="calendarSubtaskDrafts[subtask.id].due_date"
                                                :blocked-ranges="taskHolidayRanges"
                                                variant="token"
                                                :label="shortDateIt(calendarSubtaskDrafts[subtask.id].due_date)"
                                                placeholder="Scadenza"
                                                @change="saveCalendarSubtaskInline(subtask, 0)"
                                            />
                                        </div>
                                        <div class="subtask-actions">
                                            <button type="button" class="icon-btn h-9 w-9" title="Apri sottoattività" @click="openCalendarSubtask(subtask)">
                                                <ExternalLink class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button v-if="canDeleteRow(subtask)" type="button" class="icon-btn h-9 w-9 text-red-600 hover:bg-red-50" title="Elimina sottoattività" @click="removeCalendarSubtask(subtask)">
                                                <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                        </div>
                                    </div>
                                    <p v-if="!calendarPanelSubtasks().length" class="text-sm text-gray-500">Nessuna sottoattività.</p>
                                </div>
                            </section>

                            <section v-if="calendarTaskForm.id" class="content-card rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/70 p-4">
                                <DriveAttachments :key="calendarTaskForm.id" scope="tasks" :entity-id="calendarTaskForm.id" class="mb-6" />
                                <div class="mb-4 flex items-center gap-4 border-b border-gray-100 pb-3">
                                    <button
                                        type="button"
                                        :class="['text-sm font-semibold uppercase tracking-wide transition', calendarTaskFeedTab === 'comments' ? 'text-gray-900' : 'text-gray-400 hover:text-gray-700']"
                                        @click="calendarTaskFeedTab = 'comments'"
                                    >
                                        Commenti
                                    </button>
                                    <button
                                        type="button"
                                        :class="['text-sm font-semibold uppercase tracking-wide transition', calendarTaskFeedTab === 'activity' ? 'text-gray-900' : 'text-gray-400 hover:text-gray-700']"
                                        @click="calendarTaskFeedTab = 'activity'"
                                    >
                                        Attività
                                    </button>
                                </div>
                                <div v-if="calendarTaskFeedTab === 'comments'">
                                <form class="mb-5" @submit.prevent="addCalendarComment">
                                    <div class="overflow-hidden rounded-[var(--radius-sm)] border border-gray-200 bg-white/90 shadow-inner">
                                        <div class="flex flex-wrap items-center gap-1 border-b border-gray-100 bg-gray-50/80 p-2">
                                            <button type="button" class="icon-btn h-8 w-8" title="Grassetto" @mousedown.prevent @click="runCalendarCommentEditorCommand('new', 'bold')">
                                                <Bold class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn h-8 w-8" title="Corsivo" @mousedown.prevent @click="runCalendarCommentEditorCommand('new', 'italic')">
                                                <Italic class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn h-8 w-8" title="Sottolineato" @mousedown.prevent @click="runCalendarCommentEditorCommand('new', 'underline')">
                                                <Underline class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <ClearFormattingButton class="icon-btn h-8 w-8" :editor="() => calendarCommentEditorElement('new')" />
                                            <span class="mx-1 h-5 w-px bg-gray-200"></span>
                                            <button type="button" class="icon-btn h-8 w-8" title="Elenco puntato" @mousedown.prevent @click="runCalendarCommentEditorCommand('new', 'insertUnorderedList')">
                                                <List class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn h-8 w-8" title="Elenco numerato" @mousedown.prevent @click="runCalendarCommentEditorCommand('new', 'insertOrderedList')">
                                                <ListOrdered class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn h-8 w-8" title="Link" @mousedown.prevent @click="addCalendarCommentEditorLink('new')">
                                                <Link2 class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                        </div>
                                        <div
                                            class="min-h-[92px] px-4 py-3 text-sm leading-6 text-gray-800 outline-none empty:before:text-gray-400 empty:before:content-[attr(data-placeholder)]"
                                            contenteditable="true"
                                            data-calendar-comment-editor="new"
                                            v-description-links
                                            data-placeholder="Scrivi un commento..."
                                            @input="updateCalendarCommentFromEditor('new')"
                                            @blur="updateCalendarCommentFromEditor('new')"
                                        ></div>
                                    </div>
                                    <div class="mt-3 flex justify-end"><button type="submit" class="btn btn-primary px-4" :disabled="calendarCommentForm.processing">Invia</button></div>
                                </form>
                                <div class="space-y-3">
                                    <div v-for="comment in visibleCalendarPanelComments()" :key="comment.id" class="rounded-[var(--radius-sm)] border border-gray-100 bg-white px-3 py-3 text-sm transition hover:border-indigo-100 hover:shadow-sm">
                                        <div class="mb-2 flex items-center justify-between gap-3">
                                            <div class="text-xs font-medium text-gray-500">{{ comment.user_name || 'Utente' }} · {{ dateTimeIt(comment.created_at) }}</div>
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    class="text-xs font-semibold text-indigo-600 transition hover:text-indigo-500"
                                                    @click="editCalendarComment(comment)"
                                                >
                                                    Modifica
                                                </button>
                                                <button
                                                    type="button"
                                                    class="text-xs font-semibold text-red-600 transition hover:text-red-500"
                                                    @click="removeCalendarComment(comment)"
                                                >
                                                    Elimina
                                                </button>
                                            </div>
                                        </div>
                                        <div v-if="calendarEditingCommentId !== comment.id" v-description-links class="min-h-10 rounded-[var(--radius-sm)] bg-gray-50/70 px-3 py-2 text-sm leading-6 text-gray-700" v-html="comment.content"></div>
                                        <div v-else-if="calendarCommentDrafts[comment.id]" class="overflow-hidden rounded-[var(--radius-sm)] border border-gray-200 bg-white/90 shadow-inner">
                                            <div class="flex flex-wrap items-center gap-1 border-b border-gray-100 bg-gray-50/80 p-2">
                                                <button type="button" class="icon-btn h-8 w-8" title="Grassetto" @mousedown.prevent @click="runCalendarCommentEditorCommand(comment.id, 'bold')">
                                                    <Bold class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                                <button type="button" class="icon-btn h-8 w-8" title="Corsivo" @mousedown.prevent @click="runCalendarCommentEditorCommand(comment.id, 'italic')">
                                                    <Italic class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                                <button type="button" class="icon-btn h-8 w-8" title="Sottolineato" @mousedown.prevent @click="runCalendarCommentEditorCommand(comment.id, 'underline')">
                                                    <Underline class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                                <ClearFormattingButton class="icon-btn h-8 w-8" :editor="() => calendarCommentEditorElement(comment.id)" />
                                                <span class="mx-1 h-5 w-px bg-gray-200"></span>
                                                <button type="button" class="icon-btn h-8 w-8" title="Elenco puntato" @mousedown.prevent @click="runCalendarCommentEditorCommand(comment.id, 'insertUnorderedList')">
                                                    <List class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                                <button type="button" class="icon-btn h-8 w-8" title="Elenco numerato" @mousedown.prevent @click="runCalendarCommentEditorCommand(comment.id, 'insertOrderedList')">
                                                    <ListOrdered class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                                <button type="button" class="icon-btn h-8 w-8" title="Link" @mousedown.prevent @click="addCalendarCommentEditorLink(comment.id)">
                                                    <Link2 class="h-4 w-4" :stroke-width="1.7" />
                                                </button>
                                            </div>
                                            <div
                                                class="min-h-[110px] px-4 py-3 text-sm leading-6 text-gray-800 outline-none empty:before:text-gray-400 empty:before:content-[attr(data-placeholder)]"
                                                contenteditable="true"
                                                :data-calendar-comment-editor="comment.id"
                                                v-description-links
                                                data-placeholder="Commento..."
                                                @input="saveCalendarCommentInline(comment)"
                                                @blur="stopEditingCalendarComment(comment)"
                                            ></div>
                                        </div>
                                    </div>
                                    <button
                                        v-if="!calendarShowAllComments && hiddenCalendarCommentsCount()"
                                        type="button"
                                        class="text-sm font-semibold text-indigo-600 transition hover:text-indigo-500"
                                        @click="calendarShowAllComments = true"
                                    >
                                        Mostra i {{ hiddenCalendarCommentsCount() }} commenti precedenti
                                    </button>
                                    <p v-if="!calendarPanelComments().length" class="text-sm text-gray-500">Nessun commento.</p>
                                </div>
                                </div>
                                <div v-else class="space-y-3">
                                    <div v-for="activity in visibleCalendarPanelActivity()" :key="activity.id" class="rounded-[var(--radius-sm)] border border-gray-100 bg-white px-3 py-3 text-sm transition hover:border-indigo-100 hover:shadow-sm">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-indigo-300"></span>
                                            <div class="min-w-0">
                                                <div class="font-medium leading-6 text-gray-700">{{ activityText(activity) }}</div>
                                                <div class="text-xs text-gray-400">{{ dateTimeIt(activity.created_at) }}</div>
                                            </div>
                                        </div>
                                    </div>
                                    <button
                                        v-if="!calendarShowAllActivity && hiddenCalendarActivityCount()"
                                        type="button"
                                        class="text-sm font-semibold text-indigo-600 transition hover:text-indigo-500"
                                        @click="calendarShowAllActivity = true"
                                    >
                                        Mostra i {{ hiddenCalendarActivityCount() }} aggiornamenti precedenti
                                    </button>
                                    <p v-if="!calendarPanelActivity().length" class="text-sm text-gray-500">Nessuna attività registrata.</p>
                                </div>
                            </section>
                        </div>
                    </div>
                </aside>
                </div>
            </Transition>
        </div>

        <div v-else-if="section === 'projects'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(220px,0.82fr)_165px_195px_215px_auto_auto]">
                    <ClearableSearchInput v-model="projectSearch" class="sm:col-span-2 xl:col-span-1" input-class="mt-0" placeholder="Cerca per progetto, cliente o descrizione..." />
                    <AppSelect v-model="projectStatus" :options="projectArchive ? [{ value: 'all', label: 'Archiviati' }] : projectStatusOptions" :disabled="projectArchive" />
                    <AppSelect v-model="projectSort" :options="[{ value: 'created_desc', label: 'Più recenti' }, { value: 'created_asc', label: 'Meno recenti' }, { value: 'name_asc', label: 'Nome A-Z' }, { value: 'name_desc', label: 'Nome Z-A' }]" aria-label="Ordina progetti" />
                    <div ref="projectPeopleMenu" class="relative z-30">
                        <button
                            type="button"
                            :class="[
                                'form-control mt-0 flex min-h-10 items-center justify-between gap-3 px-3 py-2 text-left',
                                projectPeopleMenuOpen ? 'border-indigo-300 ring-4 ring-indigo-500/10' : '',
                            ]"
                            :aria-expanded="projectPeopleMenuOpen"
                            @click.stop="toggleProjectPeopleMenu"
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <Users class="h-4 w-4 shrink-0 text-gray-400" :stroke-width="1.7" />
                                <span class="truncate">{{ projectPeopleFilterLabel }}</span>
                            </span>
                            <ChevronDown :class="['h-4 w-4 shrink-0 text-gray-400 transition', projectPeopleMenuOpen ? 'rotate-180' : '']" :stroke-width="1.7" />
                        </button>

                        <div
                            v-if="projectPeopleMenuOpen"
                            class="app-popover field-dropdown-menu absolute left-0 right-0 top-full z-[5200] mt-2 p-4"
                            @click.stop
                        >
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wide text-gray-400">Filtra per persone</span>
                                <button
                                    v-if="projectUserIds.length"
                                    type="button"
                                    class="text-xs font-semibold text-indigo-600 hover:text-indigo-500"
                                    @click="projectUserIds = []"
                                >
                                    Pulisci
                                </button>
                            </div>
                            <div class="people-avatar-picker max-h-52">
                                <button
                                    v-for="user in users"
                                    :key="`project-filter-${user.id}`"
                                    type="button"
                                    :class="personAvatarClass(projectUserIds.includes(user.id))"
                                    :aria-pressed="projectUserIds.includes(user.id)"
                                    :aria-label="`${projectUserIds.includes(user.id) ? 'Rimuovi filtro' : 'Filtra per'} ${user.name || user.email}`"
                                    :title="user.name || user.email"
                                    @click="toggleProjectUserFilter(user.id)"
                                >
                                    <UserAvatar :user="user" size="md" />
                                </button>
                                <span v-if="!users?.length" class="text-xs text-gray-500">Nessun utente</span>
                            </div>
                        </div>
                    </div>
                    <Link v-if="canCreate" :href="route('project-templates.index')" class="btn btn-outline">
                        <CopyPlus class="h-4 w-4" :stroke-width="1.7" />
                        Modelli
                    </Link>
                    <div class="flex items-center gap-2">
                    <Link v-if="!projectArchive" :href="route('projects.archive')" class="btn btn-outline" title="Archivio progetti" aria-label="Archivio progetti"><Archive class="h-4 w-4" :stroke-width="1.7" /></Link>
                    <button v-if="canCreate && !projectArchive" type="button" class="btn btn-primary" @click="openCreate()">
                        <Plus class="h-4 w-4" :stroke-width="1.7" />
                        Nuovo Progetto
                    </button>
                    </div>
                </div>

                <section class="grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <article
                        v-for="project in projectRows"
                        :key="project.id"
                        class="content-card project-preview-card group relative border shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-lg"
                        :style="projectCardStyle(project)"
                    >
                        <Link :href="route('projects.show', project.id)" class="flex h-full min-h-[190px] flex-col p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 pr-12">
                                    <h3 class="truncate text-base font-semibold">{{ project.name }}</h3>
                                </div>
                            </div>

                            <p v-if="plainText(project.description)" class="mt-3 line-clamp-2 text-sm" :style="projectCardMutedStyle(project)">
                                {{ plainText(project.description) }}
                            </p>

                            <div v-if="projectUsers(project).length" class="mt-4 flex -space-x-2">
                                <UserAvatar
                                    v-for="user in projectUsers(project).slice(0, 4)"
                                    :key="`project-user-${project.id}-${user.id}`"
                                    :user="user"
                                    size="sm"
                                    class="ring-2 ring-white/60"
                                    :title="user.name || user.email"
                                />
                            </div>

                            <div class="mt-auto flex items-end justify-between gap-3 pt-5">
                                <span v-if="project.client_name" class="project-preview-chip project-client-pulse min-w-0 truncate border px-2 py-0.5 text-xs" :style="projectCardChipStyle(project)">{{ project.client_name }}</span>
                                <span v-else class="text-xs" :style="projectCardMutedStyle(project)">Nessun cliente</span>
                                <span class="project-preview-chip ml-auto shrink-0 border px-2 py-0.5 text-right text-xs font-medium" :style="projectCardChipStyle(project)">
                                    {{ displayValue(project.status) }}
                                </span>
                            </div>
                        </Link>

                        <button
                            v-if="canDeleteRow(project)"
                            type="button"
                            class="absolute right-4 top-4 z-10 inline-flex h-9 w-9 items-center justify-center rounded-full border border-red-100 bg-white/90 text-red-600 shadow-sm transition hover:border-red-200 hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-200"
                            :aria-label="`Elimina ${project.name}`"
                            @click.stop.prevent="remove(project)"
                        >
                            <Trash2 class="h-4 w-4" :stroke-width="1.8" />
                        </button>
                    </article>

                    <div v-if="!projectRows.length" class="content-card rounded-md border border-dashed border-gray-300 bg-white px-5 py-12 text-center text-sm text-gray-500 sm:col-span-2 lg:col-span-4">
                        {{ projectArchive ? 'Nessun progetto archiviato trovato.' : 'Nessun progetto trovato.' }}
                    </div>
                </section>
            </div>
        </div>

        <div v-else-if="section === 'absences'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div class="surface flex flex-nowrap gap-2 overflow-x-auto p-2 sm:flex-wrap sm:overflow-visible">
                    <button v-for="tab in [{ value: 'overview', label: 'Richieste', icon: CalendarX2 }, ...(canViewAbsencePresence ? [{ value: 'presence', label: 'Disponibilità e presenze', icon: CalendarDays }] : []), ...(canViewAbsenceReports ? [{ value: 'reports', label: 'Report e dati', icon: FileText }] : []), ...(isSuperadmin ? [{ value: 'rules', label: 'Regole', icon: Settings }, ...(attendanceClosures ? [{ value: 'closures', label: 'Chiusure aziendali', icon: CalendarX2 }] : [])] : [])]" :key="tab.value" type="button" :class="['settings-tab inline-flex items-center gap-2', absenceWorkspaceTab === tab.value ? 'settings-tab-active' : '']" :aria-current="absenceWorkspaceTab === tab.value ? 'page' : undefined" @click="absenceWorkspaceTab = tab.value"><component :is="tab.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />{{ tab.label }}</button>
                </div>
                <template v-if="absenceWorkspaceTab === 'overview'">
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="app-card overflow-hidden">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-500">Oggi</p>
                                <h3 class="mt-1 text-xl font-semibold text-gray-900">Assenti</h3>
                                <p class="mt-1 text-sm font-medium text-gray-500">{{ dateIt(absenceTodayIso) }}</p>
                            </div>
                            <span class="inline-flex h-10 min-w-10 items-center justify-center rounded-full bg-indigo-50 px-3 text-sm font-semibold text-indigo-700 ring-1 ring-indigo-100">
                                {{ absenceTodayRows.length }}
                            </span>
                        </div>
                        <div v-if="absenceTodayRows.length" class="grid gap-3 sm:grid-cols-2">
                            <component :is="row.closure ? 'div' : Link"
                                v-for="row in absenceTodayRows"
                                :key="row.id"
                                :href="row.closure ? undefined : route('absences.show', row.id)"
                                class="group flex min-h-[92px] items-center gap-3 rounded-[var(--radius)] border border-gray-100 bg-white/72 p-3 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-100 hover:bg-white hover:shadow-[0_16px_38px_rgba(15,23,42,0.09)]"
                            >
                                <UserAvatar :user="absenceUser(row)" size="md" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold text-gray-900">{{ row.user_name || 'Utente' }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-indigo-50 px-2 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-100">
                                            {{ absenceTypeLabels[row.type] || displayValue(row.type) }}
                                        </span>
                                        <span v-if="absenceExtraInfo(row)" class="truncate text-xs font-semibold text-gray-500">
                                            {{ absenceExtraInfo(row) }}
                                        </span>
                                    </div>
                                </div>
                            </component>
                        </div>
                        <p v-else class="rounded-[var(--radius)] border border-dashed border-gray-200 bg-white/60 px-4 py-6 text-sm text-gray-500">
                            Nessuna persona assente oggi.
                        </p>
                    </section>

                    <section class="app-card overflow-hidden">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-sky-500">Oggi</p>
                                <h3 class="mt-1 text-xl font-semibold text-gray-900">Smart working</h3>
                                <p class="mt-1 text-sm font-medium text-gray-500">{{ dateIt(absenceTodayIso) }}</p>
                            </div>
                            <span class="inline-flex h-10 min-w-10 items-center justify-center rounded-full bg-sky-50 px-3 text-sm font-semibold text-sky-700 ring-1 ring-sky-100">
                                {{ smartworkingTodayRows.length }}
                            </span>
                        </div>
                        <div v-if="smartworkingTodayRows.length" class="grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="user in smartworkingTodayRows"
                                :key="user.id"
                                class="flex min-h-[92px] items-center gap-3 rounded-[var(--radius)] border border-gray-100 bg-white/72 p-3 shadow-sm"
                            >
                                <UserAvatar :user="user" size="md" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold text-gray-900">{{ user.name || 'Utente' }}</div>
                                    <div v-if="smartworkingUserLabel(user)" class="mt-1 truncate text-xs font-semibold text-gray-500">
                                        {{ smartworkingUserLabel(user) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p v-else class="rounded-[var(--radius)] border border-dashed border-gray-200 bg-white/60 px-4 py-6 text-sm text-gray-500">
                            Nessuna persona in smart working oggi.
                        </p>
                    </section>
                </div>

                <section class="app-card">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="w-full sm:w-56">
                            <AppSelect :model-value="absenceStatus" :options="absenceStatusOptions" @update:model-value="loadAbsencePage(1, $event)" />
                        </div>
                        <button type="button" class="btn btn-outline" @click="loadAbsencePage(1, 'all')"><RotateCcw class="h-4 w-4" :stroke-width="1.7" />Reset</button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Persona</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Tipo</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Periodo</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Orario</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Codice INPS</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Allegato</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Note</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Stato</th>
                                    <th class="px-3 py-3 text-right font-semibold text-gray-600">Azioni</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="row in absenceRows" :key="row.id" class="hover:bg-gray-50">
                                    <td class="px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <UserAvatar :user="absenceUser(row)" size="sm" />
                                            <div class="min-w-0">
                                                <div class="truncate font-semibold text-gray-900">{{ row.user_name || 'Utente' }}</div>
                                                <div class="truncate text-xs text-gray-500">{{ row.user_email }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 font-medium text-gray-700">
                                        <Link :href="route('absences.show', row.id)" class="text-indigo-600 hover:text-indigo-500">
                                            {{ absenceTypeLabels[row.type] || displayValue(row.type) }}
                                        </Link>
                                    </td>
                                    <td class="px-3 py-3 text-gray-600">
                                        {{ dateIt(row.start_date) }}
                                        <span v-if="row.end_date && row.end_date !== row.start_date"> - {{ dateIt(row.end_date) }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-gray-600">
                                        <span v-if="row.start_time || row.end_time">{{ String(row.start_time || '--:--').slice(0, 5) }} - {{ String(row.end_time || '--:--').slice(0, 5) }}</span>
                                        <span v-else>-</span>
                                    </td>
                                    <td class="px-3 py-3 text-gray-600">
                                        {{ row.inps_code || '-' }}
                                    </td>
                                    <td class="px-3 py-3 text-gray-600">
                                        <a
                                            v-if="row.medical_document_path"
                                            :href="route('absences.medical-document.download', row.id)"
                                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 transition hover:text-indigo-500"
                                        >
                                            <FileText class="h-3.5 w-3.5" :stroke-width="1.7" />
                                            Apri
                                        </a>
                                        <span v-else>-</span>
                                    </td>
                                    <td class="max-w-xs px-3 py-3 text-gray-600">
                                        <div v-if="row.notes" class="line-clamp-2" v-html="row.notes"></div>
                                        <span v-else>-</span>
                                    </td>
                                    <td class="px-3 py-3">
                                        <span :class="['inline-flex rounded-full px-2 py-1 text-xs font-semibold', absenceStatusClass(row.status)]">{{ absenceStatusLabels[row.status] || row.status }}</span>
                                        <div v-if="row.revocation_requested_at" class="mt-1 text-xs font-semibold text-amber-700">Revoca richiesta</div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right">
                                        <div class="inline-flex items-center justify-end gap-1">
                                            <Link :href="route('absences.show', row.id)" class="icon-btn h-9 w-9" title="Apri richiesta" aria-label="Apri richiesta">
                                                <ExternalLink class="h-4 w-4" :stroke-width="1.7" />
                                            </Link>
                                            <button
                                                v-if="canApproveAbsence(row)"
                                                type="button"
                                                class="icon-btn h-9 w-9 text-emerald-600 hover:bg-emerald-50"
                                                title="Approva richiesta"
                                                aria-label="Approva richiesta"
                                                @click="updateAbsenceStatus(row, 'approved')"
                                            >
                                                <Check class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn h-9 w-9 text-red-600 hover:bg-red-50" title="Elimina richiesta" aria-label="Elimina richiesta" @click="remove(row)">
                                                <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!absenceRows.length">
                                    <td colspan="9" class="px-4 py-8 text-center text-gray-500">Nessuna richiesta trovata.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="absencePagination?.total" class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                        <span class="text-sm text-gray-500">{{ absencePagination.from }}–{{ absencePagination.to }} di {{ absencePagination.total }} richieste</span>
                        <nav v-if="absencePagination.lastPage > 1" class="flex items-center gap-1" aria-label="Pagine richieste assenze">
                            <button type="button" class="icon-btn h-9 w-9" :disabled="absencePageLoading || absencePagination.currentPage === 1" title="Pagina precedente" aria-label="Pagina precedente" @click="loadAbsencePage(absencePagination.currentPage - 1)"><ChevronLeft class="h-4 w-4" /></button>
                            <button v-for="pageNumber in absencePageNumbers" :key="pageNumber" type="button" :class="['h-9 min-w-9 rounded-[var(--radius-sm)] px-2 text-sm font-semibold transition', pageNumber === absencePagination.currentPage ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100']" :disabled="absencePageLoading" :aria-current="pageNumber === absencePagination.currentPage ? 'page' : undefined" @click="loadAbsencePage(pageNumber)">{{ pageNumber }}</button>
                            <button type="button" class="icon-btn h-9 w-9" :disabled="absencePageLoading || absencePagination.currentPage === absencePagination.lastPage" title="Pagina successiva" aria-label="Pagina successiva" @click="loadAbsencePage(absencePagination.currentPage + 1)"><ChevronRight class="h-4 w-4" /></button>
                        </nav>
                    </div>
                </section>
                </template>
                <template v-if="canViewAbsencePresence && absenceWorkspaceTab === 'presence'">
                    <section class="surface p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div><h3 class="text-base font-semibold text-gray-900">Disponibilità del team</h3><p class="mt-0.5 text-sm text-gray-500">{{ attendanceWeekLabel }}</p></div>
                            <div class="flex items-center gap-1">
                                <button type="button" class="icon-btn h-9 w-9" :disabled="attendanceWeek === 0" title="Settimana corrente" aria-label="Settimana corrente" @click="attendanceWeek = 0"><ChevronLeft class="h-4 w-4" /></button>
                                <button type="button" class="icon-btn h-9 w-9" :disabled="attendanceWeek === 1" title="Settimana successiva" aria-label="Settimana successiva" @click="attendanceWeek = 1"><ChevronRight class="h-4 w-4" /></button>
                            </div>
                        </div>
                        <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                            <div v-for="day in visibleAttendanceWeek" :key="day.date" class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-3">
                                <p class="text-xs font-semibold text-gray-500">{{ dateIt(day.date) }}</p>
                                <p class="mt-1 text-sm font-semibold text-gray-900">{{ day.available }}/{{ day.planned }} disponibili</p>
                                <p v-if="day.closure" class="text-xs font-medium text-[hsl(var(--primary-app))]">Chiusura aziendale</p>
                                <p v-else class="text-xs text-gray-500">{{ day.smart }} smart</p>
                            </div>
                        </div>
                    </section>
                    <section class="surface p-5">
                        <h3 class="text-base font-semibold text-gray-900">Rettifiche e ore straordinarie</h3>
                        <p class="mt-1 text-sm text-gray-500">Le ore lavorate sono calcolate automaticamente. Registra qui solo correzioni motivate o altre ore particolari.</p>
                        <form class="mt-4 grid gap-4 md:grid-cols-3 xl:grid-cols-6" @submit.prevent="saveAttendanceEntry">
                            <div><label class="block text-sm font-medium text-gray-700">Persona</label><AppSelect v-model="attendanceEntryForm.user_id" :options="attendanceUserOptions" searchable required /></div>
                            <div><label class="block text-sm font-medium text-gray-700">Giorno</label><AppDateInput v-model="attendanceEntryForm.day" /></div>
                            <div><label class="block text-sm font-medium text-gray-700">Causale</label><AppSelect v-model="attendanceEntryForm.cause" :options="attendanceEntryOptions" /></div>
                            <div><label class="block text-sm font-medium text-gray-700">Minuti</label><input v-model.number="attendanceEntryForm.minutes" type="number" min="0" max="1440" class="form-control" /></div>
                            <div><label class="block text-sm font-medium text-gray-700">{{ attendanceEntryForm.cause === 'adjustment' ? 'Motivo della rettifica' : 'Nota' }}</label><input v-model="attendanceEntryForm.note" class="form-control" :required="attendanceEntryForm.cause === 'adjustment'" /></div>
                            <button type="submit" class="btn btn-primary self-end" :disabled="attendanceEntryForm.processing || !attendanceEntryForm.user_id">Registra</button>
                        </form>
                        <p v-if="attendanceEntryForm.hasErrors" class="mt-2 text-sm text-red-600">{{ Object.values(attendanceEntryForm.errors).join(' ') }}</p>
                        <div class="mt-5 divide-y divide-gray-100">
                            <div v-for="entry in attendanceEntryRows" :key="entry.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                                <span class="min-w-0 truncate"><strong>{{ entry.user_name }}</strong> · {{ dateIt(entry.day) }} · {{ attendanceEntryCauses.find((cause) => cause.value === entry.cause)?.label || entry.cause }} · {{ entry.minutes }} min</span>
                                <button type="button" class="icon-btn h-8 w-8 shrink-0 text-red-600" title="Rimuovi registrazione" @click="requestAttendanceDelete(entry, 'attendance.entries.destroy', 'id')"><Trash2 class="h-4 w-4" /></button>
                            </div>
                            <p v-if="!attendanceEntryRows.length" class="py-4 text-sm text-gray-500">Nessuna ora registrata.</p>
                        </div>
                        <div v-if="attendanceEntryTotal > 10" class="mt-3 flex items-center justify-between gap-3 text-sm">
                            <span class="text-gray-500">{{ attendanceEntryRows.length }} di {{ attendanceEntryTotal }}</span>
                            <div class="flex items-center gap-4">
                                <button v-if="attendanceEntryRows.length < Math.min(attendanceEntryTotal, 200)" type="button" class="font-semibold text-blue-700 hover:underline disabled:opacity-50" :disabled="!!attendanceRegistryLoading" @click="loadAttendanceRegistry('entries')">{{ attendanceRegistryLoading === 'entries' ? 'Caricamento…' : 'Carica altri' }}</button>
                                <a v-if="attendanceEntryTotal > 200 && attendanceEntryRows.length >= 200" :href="route('attendance.registry.export', 'entries')" class="font-semibold text-blue-700 underline-offset-2 hover:underline">Scarica tutti</a>
                            </div>
                        </div>
                        <p v-if="attendanceRegistryError" class="mt-2 text-sm text-red-600">{{ attendanceRegistryError }}</p>
                    </section>
                </template>
                <AttendanceReport
                    v-if="canViewAbsenceReports && absenceWorkspaceTab === 'reports'"
                    :report="attendanceReport"
                    :users="isSuperadmin ? users : attendanceTeamUsers"
                    :teams="attendanceTeams"
                    :is-superadmin="isSuperadmin"
                />
                <AttendanceClosures v-if="isSuperadmin && attendanceClosures && absenceWorkspaceTab === 'closures'" :closures="attendanceClosures" />
                <template v-if="isSuperadmin && absenceWorkspaceTab === 'rules'">
                    <div class="grid items-stretch gap-6 lg:grid-cols-2">
                    <section class="surface h-full p-5">
                        <h3 class="text-base font-semibold text-gray-900">Orario e approvatori</h3>
                        <form class="mt-4 space-y-5" @submit.prevent="saveAttendanceSettings">
                            <div class="max-w-xs"><label class="block text-sm font-medium text-gray-700">Minuti lavorativi standard al giorno</label><input v-model.number="attendanceSettingsForm.default_daily_minutes" type="number" min="60" max="960" class="form-control" /></div>
                            <div><p class="text-sm font-medium text-gray-700">Giorni lavorativi</p><div class="mt-2 flex flex-wrap gap-2"><button v-for="day in attendanceWeekdays" :key="day.value" type="button" :class="['h-10 w-10 rounded-full border text-xs font-semibold transition', attendanceSettingsForm.working_days.includes(day.value) ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-200 bg-white text-gray-600']" @click="toggleAttendanceDay(day.value)">{{ day.label }}</button></div></div>
                            <div>
                                <p class="text-sm font-medium text-gray-700">Il Manager del team può approvare</p>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <button v-for="type in attendanceApprovalTypes" :key="type.value" type="button" :aria-pressed="attendanceSettingsForm.approvers[type.value] === 'admin'" :class="['attendance-approver-option flex min-h-10 items-center justify-between gap-2 rounded-[var(--radius-sm)] border px-3 py-2 text-left text-sm font-medium transition', attendanceSettingsForm.approvers[type.value] === 'admin' ? 'is-active border-blue-300 bg-blue-50 text-blue-800' : 'border-gray-200 bg-white text-gray-600 hover:border-blue-200']" @click="attendanceSettingsForm.approvers[type.value] = attendanceSettingsForm.approvers[type.value] === 'admin' ? 'superadmin' : 'admin'">
                                        {{ type.label }}<Check v-if="attendanceSettingsForm.approvers[type.value] === 'admin'" class="h-4 w-4 shrink-0" />
                                    </button>
                                </div>
                                <p class="mt-2 text-xs text-gray-500">Le tipologie non selezionate sono approvate solo dal Superadmin.</p>
                            </div>
                            <button type="submit" class="btn btn-primary" :disabled="attendanceSettingsForm.processing">Salva regole</button>
                        </form>
                    </section>
                    <section class="surface h-full p-5">
                        <h3 class="text-base font-semibold text-gray-900">Festività</h3>
                        <form class="mt-4 space-y-3" @submit.prevent="addAttendanceHoliday">
                            <div><label class="block text-sm font-medium text-gray-700">Giorno o intervallo</label><AppDateRangeInput v-model:start-day="attendanceHolidayForm.start_day" v-model:end-day="attendanceHolidayForm.end_day" /></div>
                            <div><label class="block text-sm font-medium text-gray-700">Nome festività</label><input v-model="attendanceHolidayForm.name" class="form-control" /></div>
                            <label class="flex items-center gap-2 text-sm text-gray-700"><input v-model="attendanceHolidayForm.recurs_annually" type="checkbox" class="rounded border-gray-300 text-[hsl(var(--primary-app))]" />Ripeti ogni anno</label>
                            <p v-if="attendanceHolidayForm.hasErrors" class="text-sm text-red-600">{{ Object.values(attendanceHolidayForm.errors).join(' ') }}</p>
                            <div class="flex justify-end"><button type="submit" class="btn btn-primary" :disabled="attendanceHolidayForm.processing || !attendanceHolidayForm.start_day">Salva festività</button></div>
                        </form>
                        <div class="mt-4 divide-y divide-gray-100"><div v-for="holiday in attendanceHolidays" :key="holiday.id" class="flex items-center justify-between gap-3 py-2 text-sm"><span>{{ dateIt(holiday.day) }}<template v-if="holiday.end_day && holiday.end_day !== holiday.day"> – {{ dateIt(holiday.end_day) }}</template> · {{ holiday.name }}</span><div class="flex shrink-0 items-center gap-2"><label class="flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" :checked="Boolean(holiday.recurs_annually)" class="rounded border-gray-300 text-[hsl(var(--primary-app))]" @change="toggleAttendanceHolidayRecurrence(holiday)" />Ogni anno</label><button type="button" class="icon-btn h-8 w-8 text-red-600" title="Rimuovi festività" @click="requestAttendanceDelete(holiday, 'attendance.holidays.destroy', 'id')"><Trash2 class="h-4 w-4" /></button></div></div></div>
                    </section>
                    </div>
                </template>
            </div>
        </div>

        <div v-else-if="section === 'users'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="surface flex max-w-full flex-wrap gap-2 p-2">
                        <button
                            v-for="filter in userRoleFilters"
                            :key="filter.value"
                            type="button"
                            :class="['settings-tab', userRoleFilter === filter.value ? 'settings-tab-active' : '']"
                            @click="userRoleFilter = filter.value"
                        >
                            <span>{{ filter.label }}</span>
                            <span class="rounded-full bg-white/60 px-2 py-0.5 text-[11px] text-current">{{ filter.count }}</span>
                        </button>
                    </div>
                    <button v-if="canCreate" type="button" class="btn btn-primary" @click="openCreate()">
                        <UserPlus class="h-4 w-4" :stroke-width="1.7" />
                        Crea Utente
                    </button>
                </div>

                <section v-if="(archiveRequests || []).length" class="surface mb-6 rounded-md p-5">
                    <div class="mb-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Richieste di archiviazione</h3>
                        <p class="mt-1 text-sm text-gray-500">Controlla motivazione e collegamenti prima di decidere.</p>
                    </div>
                    <div class="space-y-3">
                        <article v-for="request in archiveRequests" :key="request.id" class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ request.user_name }}</p>
                                    <p class="text-sm text-gray-500">{{ request.user_email }} · richiesta da {{ request.requester_name || request.user_name }}</p>
                                    <p class="mt-2 text-sm text-gray-700">{{ request.reason }}</p>
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" class="btn btn-outline" @click="archiveReviewTarget = request; archiveReviewDecision = 'rejected'">Rifiuta</button>
                                    <button type="button" class="btn btn-primary" @click="archiveReviewTarget = request; archiveReviewDecision = 'approved'">Approva</button>
                                </div>
                            </div>
                            <details class="mt-4 rounded-[var(--radius-sm)] border border-gray-100 bg-white px-4 py-3">
                                <summary class="cursor-pointer text-sm font-semibold text-gray-700">Elementi collegati</summary>
                                <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    <div v-for="(label, key) in { tasks: 'Task', projects: 'Progetti', clients: 'Clienti', documents: 'Documenti', passwords: 'Password condivise', requests: 'Richieste', messages: 'Messaggi', logs: 'Log' }" :key="key" class="rounded bg-gray-50 px-3 py-2 text-sm">
                                        <span class="font-medium text-gray-700">{{ label }}</span>
                                        <span class="float-right font-semibold text-gray-900">{{ request.linked_summary?.[key]?.count || 0 }}</span>
                                        <p v-if="request.linked_summary?.[key]?.items?.length" class="mt-1 line-clamp-2 text-xs text-gray-500">{{ request.linked_summary[key].items.map(item => item.label).join(', ') }}</p>
                                    </div>
                                </div>
                            </details>
                        </article>
                    </div>
                </section>

                <div v-if="usersByRole.length" class="space-y-6">
                    <section v-for="group in usersByRole" :key="group.role" class="space-y-3">
                        <div class="flex items-center gap-3">
                            <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">{{ roleLabels[group.role] }}</h3>
                            <span :class="['rounded px-2 py-0.5 text-xs font-medium', roleClass(group.role)]">{{ group.rows.length }}</span>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <article
                                v-for="user in group.rows"
                                :key="user.id"
                                class="content-card relative overflow-hidden rounded-[var(--radius-sm)] border border-white/70 bg-white/82 p-4 text-center shadow-[0_18px_45px_rgba(15,23,42,0.08)] backdrop-blur-xl transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-[0_22px_55px_rgba(79,70,229,0.14)]"
                            >
                                <button type="button" class="icon-btn absolute right-3 top-3 h-8 w-8 text-red-600 hover:bg-red-50 hover:text-red-500" title="Richiedi archiviazione" :aria-label="`Richiedi archiviazione di ${user.name || user.email}`" @click="remove(user)">
                                    <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                </button>
                                <Link :href="route('users.show', user.id)" class="block p-2">
                                    <UserAvatar :user="user" size="lg" class="mx-auto" />
                                    <div class="mt-3 min-w-0">
                                        <h4 class="truncate text-sm font-semibold text-gray-900">{{ user.name || 'Senza nome' }}</h4>
                                        <p class="mt-1 truncate text-xs text-gray-500">{{ user.email }}</p>
                                    </div>
                                </Link>
                                <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                                    <span :class="['rounded-full px-2.5 py-1 text-[11px] font-semibold', roleClass(user.role || 'guest')]">{{ roleLabels[user.role || 'guest'] || user.role || 'Cliente' }}</span>
                                    <span v-if="user.account_status && user.account_status !== 'active'" :class="['rounded-full px-2.5 py-1 text-[11px] font-semibold', user.account_status === 'suspended' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600']">
                                        {{ user.account_status === 'suspended' ? 'Sospeso' : 'Archiviato' }}
                                    </span>
                                </div>
                            </article>
                        </div>
                    </section>
                </div>

                <div v-else class="content-card rounded-md border border-dashed border-gray-300 bg-white px-5 py-12 text-center text-sm text-gray-500">
                    Nessun utente trovato.
                </div>
            </div>
        </div>

        <div v-else-if="section === 'clients'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div v-if="page.props.flash?.status" role="status" class="rounded-[var(--radius-sm)] border border-green-100 bg-green-50 px-4 py-3 text-sm text-green-700">{{ page.props.flash.status }}</div>
                <h3 v-if="!clientArchive" class="text-base font-semibold text-gray-900">Clienti attivi</h3>
                <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_220px_185px_auto]">
                    <ClearableSearchInput v-model="clientSearch" input-class="mt-0" placeholder="Cerca per nome, ragione sociale, email, P.IVA o citta..." />
                    <AppSelect
                        v-model="clientService"
                        :options="namedOptions(services, { value: 'all', label: 'Tutti i servizi' })"
                        searchable
                    />
                    <AppSelect v-model="clientSort" :options="[{ value: 'created_desc', label: 'Più recenti' }, { value: 'name_asc', label: 'Nome A-Z' }, { value: 'name_desc', label: 'Nome Z-A' }]" aria-label="Ordina clienti" />
                    <div class="flex items-center gap-2">
                        <Link v-if="canCreate" :href="route('clients.import')" class="btn btn-outline inline-flex h-full items-center justify-center px-3" title="Importa clienti da CSV" aria-label="Importa clienti da CSV"><FileUp class="h-4 w-4" :stroke-width="1.7" /></Link>
                        <Link v-if="!clientArchive" :href="route('clients.archive')" class="btn btn-outline inline-flex h-full items-center justify-center px-3" title="Archivio clienti" aria-label="Archivio clienti"><Archive class="h-4 w-4" :stroke-width="1.7" /></Link>
                        <button v-if="canCreate && !clientArchive" type="button" class="btn btn-primary" @click="openCreate()"><Plus class="h-4 w-4" :stroke-width="1.7" />Nuovo Cliente</button>
                    </div>
                </div>

                <div class="grid gap-6">
                    <section v-if="false" class="rounded-md bg-white p-5 shadow-sm">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="font-semibold text-gray-900">{{ editing ? 'Modifica cliente' : 'Nuovo cliente' }}</h3>
                            <button v-if="editing" type="button" class="text-sm text-gray-500 hover:text-gray-800" @click="resetForm">Annulla</button>
                        </div>

                        <form class="space-y-4" @submit.prevent="submit">
                            <div v-for="field in fields" :key="field.name">
                                <label class="block text-sm font-medium text-gray-700">{{ field.label }}</label>
                                <textarea v-if="field.type === 'textarea'" v-model="form[field.name]" rows="4" class="form-control" />
                                <AppSelect
                                    v-else-if="['select', 'client', 'project', 'service'].includes(field.type)"
                                    v-model="form[field.name]"
                                    :options="fieldSelectOptions(field)"
                                    placeholder="Seleziona"
                                    searchable
                                />
                                <div v-else-if="field.type === 'user'" class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-if="!field.required"
                                        type="button"
                                        :class="personAvatarClass(!form[field.name])"
                                        aria-label="Nessuna persona"
                                        title="Nessuna persona"
                                        @click="form[field.name] = ''"
                                    >
                                        <span class="text-xs font-semibold">-</span>
                                    </button>
                                    <button
                                        v-for="user in users"
                                        :key="`${field.name}-${user.id}`"
                                        type="button"
                                        :class="personAvatarClass(form[field.name] === user.id)"
                                        :aria-pressed="form[field.name] === user.id"
                                        :aria-label="`Seleziona ${user.name || user.email}`"
                                        :title="user.name || user.email"
                                        @click="form[field.name] = user.id"
                                    >
                                        <UserAvatar :user="user" size="md" />
                                    </button>
                                </div>
                                <label v-else-if="field.type === 'checkbox'" class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                    <input v-model="form[field.name]" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                                    Si
                                </label>
                                <input v-else v-model="form[field.name]" :type="field.type" class="form-control" :required="field.required" />
                                <div v-if="form.errors[field.name]" class="mt-1 text-sm text-red-600">{{ form.errors[field.name] }}</div>
                            </div>
                            <button type="submit" class="inline-flex w-full justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50" :disabled="form.processing">
                                {{ editing ? 'Salva modifiche' : 'Crea cliente' }}
                            </button>
                        </form>
                    </section>

                    <section class="grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <article
                            v-for="client in clientRows"
                            :key="client.id"
                            class="content-card group relative rounded-md border border-gray-200 bg-white shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md"
                            @mouseenter="startClientServicesAutoScroll"
                            @mouseleave="stopClientServicesAutoScroll"
                        >
                            <Link :href="route('clients.show', client.id)" class="block h-full p-5">
                                <div class="min-w-0 pr-9">
                                    <h3 class="truncate text-base font-semibold text-gray-900">{{ client.name }}</h3>
                                    <p v-if="client.legal_name && client.legal_name !== client.name" class="mt-0.5 truncate text-sm text-gray-500">{{ client.legal_name }}</p>
                                </div>

                                <div class="mt-4 space-y-1 text-sm text-gray-600">
                                    <p v-if="client.email" class="truncate">{{ client.email }}</p>
                                    <p v-if="client.phone" class="truncate">{{ client.phone }}</p>
                                    <p v-if="client.city || client.province" class="truncate">{{ [client.city, client.province].filter(Boolean).join(', ') }}</p>
                                    <p v-if="client.vat_number" class="truncate text-xs text-gray-500">P.IVA {{ client.vat_number }}</p>
                                </div>

                                <div
                                    class="client-services-carousel mt-4 max-w-full"
                                    @pointerdown.stop="startClientServicesDrag"
                                    @wheel.stop="scrollClientServicesWheel"
                                    @click="blockClientServicesClick"
                                >
                                    <span
                                        v-for="service in client.services || []"
                                        :key="service.id"
                                        data-services-original
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-medium"
                                        :style="{ borderColor: `${service.color || '#64748b'}55`, color: service.color || '#64748b', backgroundColor: `${service.color || '#64748b'}18` }"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full" :style="{ backgroundColor: service.color || '#64748b' }"></span>
                                        {{ service.name }}
                                    </span>
                                    <span
                                        v-for="service in client.services || []"
                                        :key="`loop-${service.id}`"
                                        data-services-loop-copy
                                        aria-hidden="true"
                                        class="client-services-loop-copy inline-flex shrink-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-medium"
                                        :style="{ borderColor: `${service.color || '#64748b'}55`, color: service.color || '#64748b', backgroundColor: `${service.color || '#64748b'}18` }"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full" :style="{ backgroundColor: service.color || '#64748b' }"></span>
                                        {{ service.name }}
                                    </span>
                                    <span v-if="!(client.services || []).length" class="shrink-0 text-xs text-gray-400">Nessun servizio collegato</span>
                                </div>
                            </Link>

                            <button
                                v-if="canDeleteRow(client)"
                                type="button"
                                class="absolute right-4 top-4 z-10 inline-flex h-9 w-9 items-center justify-center rounded-full border border-red-100 bg-white/90 text-red-600 shadow-sm transition hover:border-red-200 hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-200"
                                :aria-label="`Elimina ${client.name}`"
                                @click.stop.prevent="remove(client)"
                            >
                                <Trash2 class="h-4 w-4" :stroke-width="1.8" />
                            </button>
                        </article>

                        <div v-if="!clientRows.length && !clientLoading && !clientLoadError" class="content-card rounded-md border border-dashed border-gray-300 bg-white px-5 py-12 text-center text-sm text-gray-500 sm:col-span-2 lg:col-span-4">
                            {{ clientArchive ? 'Nessun cliente archiviato trovato.' : 'Nessun cliente trovato.' }}
                        </div>
                    </section>
                    <div v-if="clientPaging.hasMore || clientLoading || clientLoadError" ref="clientSentinel" class="flex min-h-12 items-center justify-center gap-3 text-sm text-gray-500">
                        <span v-if="clientLoading" role="status">Caricamento...</span>
                        <button v-else class="btn btn-outline" @click="loadClientPage()">{{ clientLoadError || 'Carica altri' }}</button>
                    </div>
                    <p v-if="!clientLoading" class="text-center text-xs text-gray-500">{{ clientRows.length }} di {{ clientPaging.total }} clienti</p>
                </div>
            </div>
        </div>

        <div v-else-if="section === 'tasks'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <p v-if="['reconnecting', 'unavailable'].includes(calendarRealtimeState)" role="status" class="text-sm text-amber-700">
                    {{ calendarRealtimeState === 'unavailable' ? 'Aggiornamento in tempo reale non disponibile. Ricarica la pagina per riconnetterti.' : 'Riconnessione alle task in corso...' }}
                </p>
                <div class="surface flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Task</p>
                        <h2 class="text-lg font-bold text-gray-950">{{ taskPeriod === 'all' || taskSearch.trim() ? 'Tutti i periodi' : taskWeekLabel }}</h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <AppSelect v-model="taskPeriod" :options="[{ value: 'all', label: 'Tutti i periodi' }, { value: 'week', label: 'Settimana selezionata' }]" aria-label="Periodo delle task" />
                        <button v-if="taskPeriod === 'week' && !taskSearch.trim()" type="button" class="icon-btn" @click="changeTaskWeek(-1)">
                            <span class="sr-only">Settimana precedente</span>
                            <ChevronLeft class="h-4 w-4" :stroke-width="1.7" />
                        </button>
                        <button v-if="taskPeriod === 'week' && !taskSearch.trim()" type="button" class="btn btn-outline" @click="resetTaskWeek">Oggi</button>
                        <button v-if="taskPeriod === 'week' && !taskSearch.trim()" type="button" class="icon-btn" @click="changeTaskWeek(1)">
                            <span class="sr-only">Settimana successiva</span>
                            <ChevronRight class="h-4 w-4" :stroke-width="1.7" />
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto pb-1">
                <div class="task-filter-bar grid min-w-[760px] items-center gap-2 grid-cols-[minmax(120px,1fr)_120px_130px_110px_140px_38px_38px_38px]">
                    <ClearableSearchInput v-model="taskSearch" class="min-w-0" input-class="mt-0 h-[38px]" placeholder="Cerca task, cliente, progetto o servizio..." />
                    <AppSelect v-model="taskStatus" :options="taskStatusOptions" />
                    <AppSelect v-model="taskPriority" :options="taskPriorityOptions" />
                    <AppSelect v-model="taskType" :options="taskTypeOptions" />
                    <div class="min-w-0">
                        <button type="button" class="form-control mt-0 flex items-center justify-between gap-2 text-left" :aria-expanded="taskUserFilterOpen" @click.stop="toggleTaskUserFilter($event)">
                            <span class="truncate">{{ taskUnassignedOnly ? 'Non assegnate' : `Utenti${taskUserIds.length ? ` (${taskUserIds.length})` : ''}` }}</span>
                            <ChevronDown class="h-4 w-4 shrink-0 text-gray-400" />
                        </button>
                        <Teleport to="body">
                            <div v-if="taskUserFilterOpen" class="fixed inset-0 z-[7600] bg-transparent" @click.self="taskUserFilterOpen = false" @keydown.esc="taskUserFilterOpen = false">
                                <div class="app-popover field-dropdown-menu fixed w-80 max-w-[calc(100vw-2rem)] p-3" :style="taskUserFilterStyle" @click.stop>
                                    <label class="mb-3 flex cursor-pointer items-center gap-2 border-b border-gray-100 pb-3 text-sm font-medium text-gray-700">
                                        <input v-model="taskUnassignedOnly" type="checkbox" class="rounded border-gray-300 text-[hsl(var(--primary-app))] focus:ring-[hsl(var(--primary-app))]" @change="taskUserIds = []" />
                                        Non assegnate
                                    </label>
                                    <div class="people-avatar-picker max-h-64">
                                        <button v-for="user in users" :key="`task-filter-${user.id}`" type="button" :class="personAvatarClass(taskUserIds.includes(user.id))" :aria-pressed="taskUserIds.includes(user.id)" :aria-label="user.name || user.email" :title="user.name || user.email" @click="toggleTaskFilterUser(user.id)">
                                            <UserAvatar :user="user" size="md" />
                                        </button>
                                    </div>
                                    <button v-if="taskUserIds.length || taskUnassignedOnly" type="button" class="mt-2 text-xs font-semibold text-indigo-600" @click="taskUserIds = []; taskUnassignedOnly = false">Azzera filtro</button>
                                </div>
                            </div>
                        </Teleport>
                    </div>
                    <button v-if="canCreate" type="button" class="icon-btn h-[38px] w-[38px] bg-[hsl(var(--primary-app))] text-white" title="Nuova task" aria-label="Nuova task" @click="openCreate({ task_type: 'project' })"><Briefcase class="h-4 w-4" :stroke-width="1.7" /></button>
                    <button v-if="canCreate" type="button" class="icon-btn h-[38px] w-[38px] task-tone task-tone-ongoing border border-amber-200 bg-amber-50 text-amber-700" title="Nuova task continuativa" aria-label="Nuova task continuativa" @click="openCreate({ task_type: 'ongoing' })"><RefreshCw class="h-4 w-4" :stroke-width="1.7" /></button>
                    <button v-if="canCreate" type="button" class="icon-btn h-[38px] w-[38px] task-tone task-tone-meeting border border-violet-200 bg-violet-50 text-violet-700" title="Nuovo meeting" aria-label="Nuovo meeting" @click="openCreate({ task_type: 'meeting', due_time: '09:00' })"><CalendarClock class="h-4 w-4" :stroke-width="1.7" /></button>
                </div>
                </div>

                <div class="grid gap-4">
                    <section v-if="false" class="rounded-md bg-white p-5 shadow-sm">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="font-semibold text-gray-900">{{ editing ? 'Modifica task' : 'Nuovo task' }}</h3>
                            <button v-if="editing" type="button" class="text-sm text-gray-500 hover:text-gray-800" @click="resetForm">Annulla</button>
                        </div>

                        <form class="space-y-4" @submit.prevent="submit">
                            <div v-for="field in fields" v-show="shouldShowField(field)" :key="field.name">
                                <label class="block text-sm font-medium text-gray-700">{{ field.label }}</label>
                                <textarea v-if="field.type === 'textarea'" v-model="form[field.name]" rows="4" class="form-control" />
                                <AppSelect
                                    v-else-if="['select', 'client', 'project', 'service'].includes(field.type)"
                                    v-model="form[field.name]"
                                    :options="fieldSelectOptions(field)"
                                    placeholder="Seleziona"
                                    searchable
                                />
                                <div v-else-if="field.type === 'user'" class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-if="!field.required"
                                        type="button"
                                        :class="personAvatarClass(!form[field.name])"
                                        aria-label="Nessuna persona"
                                        title="Nessuna persona"
                                        @click="form[field.name] = ''"
                                    >
                                        <span class="text-xs font-semibold">-</span>
                                    </button>
                                    <button
                                        v-for="user in users"
                                        :key="`${field.name}-${user.id}`"
                                        type="button"
                                        :class="personAvatarClass(form[field.name] === user.id)"
                                        :aria-pressed="form[field.name] === user.id"
                                        :aria-label="`Seleziona ${user.name || user.email}`"
                                        :title="user.name || user.email"
                                        @click="form[field.name] = user.id"
                                    >
                                        <UserAvatar :user="user" size="md" />
                                    </button>
                                </div>
                                <label v-else-if="field.type === 'checkbox'" class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                    <input v-model="form[field.name]" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                                    Si
                                </label>
                                <input v-else v-model="form[field.name]" :type="field.type" class="form-control" :required="field.required" />
                                <div v-if="form.errors[field.name]" class="mt-1 text-sm text-red-600">{{ form.errors[field.name] }}</div>
                            </div>
                            <div class="rounded-md border border-gray-100 bg-gray-50 p-3">
                                <div class="mb-3 flex items-center justify-between">
                                    <h4 class="text-sm font-semibold text-gray-900">{{ form.task_type === 'meeting' ? 'Partecipanti' : 'Persone' }}</h4>
                                    <span class="text-xs text-gray-500">{{ (form.assignee_ids || []).length }} assegnati</span>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <div class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">{{ form.task_type === 'meeting' ? 'Partecipanti' : 'Assegnatari' }}</div>
                                        <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto pr-1">
                                            <button
                                                v-for="user in users"
                                                :key="`assignee-${user.id}`"
                                                type="button"
                                                :class="personAvatarClass((form.assignee_ids || []).includes(user.id))"
                                                :aria-pressed="(form.assignee_ids || []).includes(user.id)"
                                                :aria-label="`${(form.assignee_ids || []).includes(user.id) ? 'Rimuovi' : 'Assegna'} ${user.name || user.email}`"
                                                :title="user.name || user.email"
                                                @click="toggleFormPerson('assignee_ids', user.id)"
                                            >
                                                <UserAvatar :user="user" size="md" />
                                            </button>
                                            <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">Follower</div>
                                        <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto pr-1">
                                            <button
                                                v-for="user in users"
                                                :key="`follower-${user.id}`"
                                                type="button"
                                                :class="personAvatarClass((form.follower_ids || []).includes(user.id))"
                                                :aria-pressed="(form.follower_ids || []).includes(user.id)"
                                                :aria-label="`${(form.follower_ids || []).includes(user.id) ? 'Rimuovi follower' : 'Aggiungi follower'} ${user.name || user.email}`"
                                                :title="user.name || user.email"
                                                @click="toggleFormPerson('follower_ids', user.id)"
                                            >
                                                <UserAvatar :user="user" size="md" />
                                            </button>
                                            <p v-if="!users?.length" class="text-xs text-gray-500">Nessun utente disponibile.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="inline-flex w-full justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50" :disabled="form.processing">
                                {{ editing ? 'Salva modifiche' : 'Crea task' }}
                            </button>
                        </form>
                    </section>

                    <section class="grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div v-for="[status, label] in taskColumns" :key="status" class="content-card min-h-[520px] rounded-md border border-gray-200 bg-gray-50">
                            <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                                <h3 class="text-sm font-semibold text-gray-800">{{ label }}</h3>
                                <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-gray-500">{{ tasksByStatus(status).length }}</span>
                            </div>
                            <div class="space-y-3 p-3">
                                <article
                                    v-for="task in tasksByStatus(status)"
                                    :key="task.id"
                                    :class="[
                                        'content-card task-type-card relative rounded-[var(--radius-sm)] border p-3 shadow-sm transition hover:shadow',
                                        taskTypeClass(task.task_type),
                                        task.status === 'done' ? 'task-card-done' : '',
                                    ]"
                                >
                                    <button
                                        v-if="canDeleteRow(task)"
                                        type="button"
                                        class="absolute right-3 top-3 z-10 inline-flex h-8 w-8 items-center justify-center rounded-full border border-red-100 bg-white/86 text-red-500 shadow-sm transition hover:border-red-200 hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-200"
                                        :aria-label="`Elimina ${task.title}`"
                                        @click.stop.prevent="remove(task)"
                                    >
                                        <Trash2 class="h-4 w-4" :stroke-width="1.8" />
                                    </button>
                                    <Link :href="route('tasks.show', task.id)" class="block min-w-0">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0 pr-9">
                                                <h4 :class="['truncate text-sm font-semibold text-gray-900', task.status === 'done' ? 'line-through opacity-60' : '']">{{ task.title }}</h4>
                                            </div>
                                        </div>
                                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="rounded-full px-2 py-0.5 text-[10px] font-semibold shadow-[inset_0_1px_0_rgba(255,255,255,0.28)]"
                                                :style="{ backgroundColor: priorityColor(task.priority), color: priorityTextColor(task.priority) }"
                                            >
                                                {{ displayValue(task.priority) }}
                                            </span>
                                            <span v-if="task.client_name" class="min-w-0 max-w-full truncate rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-600 shadow-[inset_0_1px_0_rgba(255,255,255,0.28)]">{{ task.client_name }}</span>
                                        </div>
                                        <div class="mt-4 flex items-center justify-between gap-3 text-[11px] leading-none text-gray-500">
                                            <div class="inline-flex min-w-0 items-center gap-2.5">
                                                <span
                                                    v-if="blockedDependencyCount(task)"
                                                    class="inline-flex items-center text-rose-700"
                                                    :title="`Task bloccata da ${blockedDependencyCount(task)} dipendenze`"
                                                >
                                                    <GitBranch class="h-3.5 w-3.5" :stroke-width="1.8" />
                                                </span>
                                                <span v-if="task.subtask_count" class="inline-flex items-center gap-1 font-semibold text-gray-500">
                                                    <span>{{ task.subtask_count }}</span>
                                                    <svg class="h-3.5 w-3.5 fill-current" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                        <path :d="subtaskIconPath" />
                                                    </svg>
                                                </span>
                                                <span v-if="task.due_time" class="inline-flex items-center gap-1 font-semibold text-gray-500">
                                                    <Clock class="h-3.5 w-3.5" :stroke-width="1.8" />
                                                    <span>{{ String(task.due_time).slice(0, 5) }}</span>
                                                </span>
                                            </div>
                                            <span class="ml-auto shrink-0 text-right font-medium">{{ task.due_date ? dateIt(task.due_date) : 'Senza scadenza' }}</span>
                                        </div>
                                    </Link>
                                </article>
                                <div v-if="!tasksByStatus(status).length" class="content-card rounded-md border border-dashed border-gray-300 bg-white px-3 py-8 text-center text-xs text-gray-500">
                                    Nessun task.
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div v-else-if="section === 'settings'" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div v-if="page.props.flash?.status" class="rounded-md border border-green-100 bg-green-50 px-4 py-3 text-sm text-green-700">
                    {{ page.props.flash.status }}
                </div>

                <div class="surface flex flex-nowrap gap-1 overflow-x-auto p-2" role="tablist" aria-label="Impostazioni">
                    <button
                        v-for="group in settingsGroups"
                        :key="group.id"
                        type="button"
                        role="tab"
                        :aria-selected="settingsGroup.id === group.id"
                        :class="['settings-tab flex-none whitespace-nowrap sm:flex-1 sm:justify-center', settingsGroup.id === group.id ? 'settings-tab-active' : '']"
                        @click="settingsTab = group.tabs[0]"
                    >
                        <component :is="group.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                        {{ group.label }}
                    </button>
                </div>
                <div v-if="settingsSubtabs.length > 1" class="flex flex-nowrap items-center gap-2 overflow-x-auto pb-1" aria-label="Sezioni impostazioni">
                    <button v-for="tab in settingsSubtabs" :key="tab[0]" type="button" :class="['settings-tab flex-none whitespace-nowrap', settingsTab === tab[0] ? 'settings-tab-active' : '']" :aria-pressed="settingsTab === tab[0]" @click="settingsTab = tab[0]">
                        <component :is="tab[2]" class="h-4 w-4 shrink-0" :stroke-width="1.7" />{{ tab[1] }}
                    </button>
                </div>

                <section v-if="settingsTab === 'personalizzazione'" class="grid gap-6 lg:grid-cols-[1fr_320px]">
                    <section v-if="isSuperadmin" class="app-card lg:col-span-2">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h3 class="section-title"><span class="section-icon"><WandSparkles class="h-4 w-4" :stroke-width="1.7" /></span>Tema evento</h3>
                            <button type="button" class="btn btn-primary" :disabled="eventThemeSaving || eventThemeUnchanged" @click="saveEventTheme()">
                                <Save class="h-4 w-4" :stroke-width="1.7" />{{ eventThemeScope === 'personal' ? 'Avvia test personale' : 'Applica a tutti, incluso me' }}
                            </button>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <div class="flex max-w-full flex-wrap gap-1 rounded-[var(--radius-sm)] bg-gray-100 p-1" role="group" aria-label="Visibilità del tema">
                                <button v-for="option in [{ value: 'global', label: 'Tema per tutti' }, { value: 'personal', label: 'Test solo sul mio account' }]" :key="option.value" type="button" :aria-pressed="eventThemeScope === option.value" :disabled="eventThemeSaving" :class="['settings-tab', eventThemeScope === option.value ? 'settings-tab-active' : '']" @click="eventThemeScope = option.value">{{ option.label }}</button>
                            </div>
                            <button v-if="personalThemeActive" type="button" class="btn btn-outline" :disabled="eventThemeSaving" @click="saveEventTheme('inherit')">Termina test personale</button>
                            <span class="text-sm text-gray-500">Tema condiviso: {{ eventThemeOptions.find(theme => theme.id === page.props.eventThemeSettings?.global)?.label }}</span>
                            <span v-if="personalThemeActive" class="text-sm font-semibold text-[hsl(var(--primary-app))]">Test personale attivo: {{ eventThemeOptions.find(theme => theme.id === page.props.eventThemeSettings?.personal)?.label }}</span>
                        </div>
                        <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" role="radiogroup" aria-label="Tema della piattaforma">
                            <button
                                v-for="theme in eventThemeOptions" :key="theme.id" type="button" role="radio"
                                :aria-checked="selectedEventTheme === theme.id" :aria-label="theme.label"
                                :class="['event-theme-choice', selectedEventTheme === theme.id ? 'is-selected' : '']"
                                :data-season-choice="theme.id"
                                @click="selectedEventTheme = theme.id"
                            >
                                <span>{{ theme.label }}</span>
                                <Check v-if="selectedEventTheme === theme.id" class="h-4 w-4" :stroke-width="2" />
                            </button>
                        </div>
                    </section>
                    <div class="grid gap-6 md:grid-cols-2 lg:col-span-2">
                        <section v-for="group in [{ type: 'office', title: 'Sedi di lavoro', singular: 'sede' }, { type: 'department', title: 'Reparti', singular: 'reparto' }]" :key="group.type" class="app-card">
                            <h3 class="section-title"><span class="section-icon"><Building2 v-if="group.type === 'office'" class="h-4 w-4" :stroke-width="1.7" /><Users v-else class="h-4 w-4" :stroke-width="1.7" /></span>{{ group.title }}</h3>
                            <div class="mt-4 space-y-2">
                                <div v-for="item in (organizationOptions || []).filter(option => option.type === group.type)" :key="item.id" class="flex min-h-10 items-center gap-2 border-b border-gray-100 py-1.5">
                                    <template v-if="organizationEditingId === item.id">
                                        <input v-model="organizationEditingName" class="form-control mt-0 min-w-0 flex-1" :aria-label="`Nome ${group.singular}`" @keyup.enter="saveOrganizationOption(item.id)" @keyup.esc="organizationEditingId = null" />
                                        <button type="button" class="icon-btn" title="Salva" :disabled="organizationSaving" @click="saveOrganizationOption(item.id)"><Check class="h-4 w-4" /></button>
                                        <button type="button" class="icon-btn" title="Annulla" @click="organizationEditingId = null"><X class="h-4 w-4" /></button>
                                    </template>
                                    <template v-else>
                                        <span class="min-w-0 flex-1 truncate text-sm text-gray-800">{{ item.name }}</span>
                                        <button type="button" class="icon-btn" :title="`Modifica ${group.singular}`" @click="organizationEditingId = item.id; organizationEditingName = item.name; organizationError = ''"><Pencil class="h-4 w-4" /></button>
                                        <button type="button" class="icon-btn text-red-600" :title="`Rimuovi ${group.singular}`" :disabled="organizationSaving" @click="removeOrganizationOption(item)"><Trash2 class="h-4 w-4" /></button>
                                    </template>
                                </div>
                                <p v-if="!(organizationOptions || []).some(option => option.type === group.type)" class="text-sm text-gray-500">Nessuna voce configurata.</p>
                            </div>
                            <form class="mt-4 flex gap-2" @submit.prevent="addOrganizationOption(group.type)">
                                <input v-model="organizationDrafts[group.type]" class="form-control mt-0 min-w-0 flex-1" :placeholder="`Nuovo ${group.singular}`" :aria-label="`Nuovo ${group.singular}`" maxlength="255" />
                                <button type="submit" class="btn btn-primary" :disabled="organizationSaving || !organizationDrafts[group.type]?.trim()"><Plus class="h-4 w-4" />Aggiungi</button>
                            </form>
                        </section>
                        <p v-if="organizationError" class="text-sm text-red-600 md:col-span-2">{{ organizationError }}</p>
                    </div>
                </section>


                <section v-else-if="settingsTab === 'smtp'" class="space-y-6">
                    <form class="app-card" @submit.prevent="saveEmailSettings">
                        <h3 class="section-title"><span class="section-icon"><Mail class="h-4 w-4" :stroke-width="1.7" /></span>Email e SMTP</h3>
                        <div class="mt-5 grid gap-4 md:grid-cols-3">
                            <label class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/70 p-3 text-sm text-gray-700">
                                <span class="flex items-center justify-between gap-3">
                                    <span>
                                        <span class="block font-semibold text-gray-900">SMTP attivo</span>
                                        <span class="mt-0.5 block text-xs text-gray-500">Usa queste credenziali per inviare email dalla piattaforma.</span>
                                    </span>
                                    <input v-model="emailSettingsForm.smtp_enabled" type="checkbox" class="sr-only" />
                                    <span
                                        class="relative h-6 w-11 shrink-0 rounded-full transition"
                                        :class="emailSettingsForm.smtp_enabled ? 'bg-[hsl(var(--primary-app))]' : 'bg-gray-200'"
                                    >
                                        <span
                                            class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white shadow-sm transition"
                                            :class="emailSettingsForm.smtp_enabled ? 'translate-x-5' : 'translate-x-0'"
                                        ></span>
                                    </span>
                                </span>
                                <span class="mt-2 block text-xs font-semibold" :class="emailSettingsForm.smtp_enabled ? 'text-emerald-600' : 'text-gray-400'">
                                    {{ emailSettingsForm.smtp_enabled ? 'Attivo' : 'Disattivo' }}
                                </span>
                            </label>
                            <label class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/70 p-3 text-sm text-gray-700">
                                <span class="flex items-center justify-between gap-3">
                                    <span>
                                        <span class="block font-semibold text-gray-900">TLS/SSL</span>
                                        <span class="mt-0.5 block text-xs text-gray-500">Connessione cifrata verso il server SMTP.</span>
                                    </span>
                                    <input v-model="emailSettingsForm.smtp_secure" type="checkbox" class="sr-only" />
                                    <span
                                        class="relative h-6 w-11 shrink-0 rounded-full transition"
                                        :class="emailSettingsForm.smtp_secure ? 'bg-[hsl(var(--primary-app))]' : 'bg-gray-200'"
                                    >
                                        <span
                                            class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white shadow-sm transition"
                                            :class="emailSettingsForm.smtp_secure ? 'translate-x-5' : 'translate-x-0'"
                                        ></span>
                                    </span>
                                </span>
                                <span class="mt-2 block text-xs font-semibold" :class="emailSettingsForm.smtp_secure ? 'text-emerald-600' : 'text-gray-400'">
                                    {{ emailSettingsForm.smtp_secure ? 'Attivo' : 'Disattivo' }}
                                </span>
                            </label>
                            <input v-model="emailSettingsForm.smtp_host" class="form-control mt-0" placeholder="Host SMTP" />
                            <input v-model="emailSettingsForm.smtp_port" type="number" class="form-control mt-0" placeholder="Porta" />
                            <input v-model="emailSettingsForm.smtp_username" class="form-control mt-0" placeholder="Username" />
                            <div>
                                <input v-model="emailSettingsForm.smtp_password" type="password" class="form-control mt-0" placeholder="Nuova password SMTP" autocomplete="new-password" />
                                <p v-if="emailSettingsForm.smtp_password_saved" class="mt-1 text-xs font-medium text-emerald-600">Password SMTP salvata. Compila questo campo solo per sostituirla.</p>
                                <p v-else class="mt-1 text-xs text-gray-500">Nessuna password SMTP salvata.</p>
                            </div>
                            <input v-model="emailSettingsForm.smtp_from_email" type="email" class="form-control mt-0" placeholder="Email mittente" />
                            <input v-model="emailSettingsForm.smtp_from_name" class="form-control mt-0" placeholder="Nome mittente" />
                            <input v-model="emailSettingsForm.smtp_reply_to" type="email" class="form-control mt-0" placeholder="Reply-to" />
                            <input v-model="emailSettingsForm.pec_username" class="form-control mt-0" placeholder="PEC username" />
                            <div>
                                <input v-model="emailSettingsForm.pec_password" type="password" class="form-control mt-0" placeholder="Nuova password PEC" autocomplete="new-password" />
                                <p v-if="emailSettingsForm.pec_password_saved" class="mt-1 text-xs font-medium text-emerald-600">Password PEC salvata. Compila questo campo solo per sostituirla.</p>
                                <p v-else class="mt-1 text-xs text-gray-500">Nessuna password PEC salvata.</p>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-5" :disabled="emailSettingsForm.processing">
                            <Save class="h-4 w-4" :stroke-width="1.7" />
                            Salva email
                        </button>
                    </form>

                    <form class="app-card" @submit.prevent="sendTestEmail">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h3 class="section-title"><span class="section-icon"><Mail class="h-4 w-4" :stroke-width="1.7" /></span>Test invio email</h3>
                                <p class="mt-2 text-sm text-gray-500">Invia una mail di prova usando la configurazione SMTP salvata.</p>
                            </div>
                        </div>
                        <div class="mt-5 grid gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-start">
                            <div>
                                <input v-model="testEmailForm.recipient" type="email" class="form-control mt-0" placeholder="Destinatario test" autocomplete="email" />
                                <p v-if="testEmailForm.errors.recipient" class="mt-1 text-sm text-red-600">{{ testEmailForm.errors.recipient }}</p>
                                <p v-else-if="testEmailForm.recentlySuccessful" class="mt-1 text-sm font-medium text-emerald-600">Mail di test inviata.</p>
                            </div>
                            <button type="submit" class="btn btn-outline h-[42px] self-start" :disabled="testEmailForm.processing">
                                <Mail class="h-4 w-4" :stroke-width="1.7" />
                                {{ testEmailForm.processing ? 'Invio...' : 'Invia test' }}
                            </button>
                        </div>
                    </form>
                </section>

                <section v-else-if="settingsTab === 'figma'" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <form class="app-card" @submit.prevent="saveFigmaSettings">
                        <h3 class="section-title"><span class="section-icon"><PanelsTopLeft class="h-4 w-4" :stroke-width="1.7" /></span>Connessione Figma</h3>
                        <p class="mt-2 text-sm text-gray-500">Collega il team Figma per selezionare cartelle e file nelle schede dei progetti Web.</p>
                        <div class="mt-5 grid gap-5">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Team ID</label>
                                <input v-model="figmaSettingsForm.team_id" class="form-control" placeholder="ID del team Figma" />
                                <p class="mt-1 text-xs text-gray-500">È il valore presente nell’indirizzo della pagina Team di Figma.</p>
                                <p v-if="figmaSettingsForm.errors.team_id" class="mt-1 text-sm text-red-600">{{ figmaSettingsForm.errors.team_id }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Personal Access Token</label>
                                <input v-model="figmaSettingsForm.token" type="password" class="form-control" placeholder="Nuovo token Figma" autocomplete="new-password" />
                                <p v-if="figmaSettingsForm.token_saved" class="mt-1 text-xs font-medium text-emerald-600">Token salvato e cifrato. Compila il campo solo per sostituirlo.</p>
                                <p v-else class="mt-1 text-xs text-gray-500">Genera un token Figma con i permessi folders:read, file_metadata:read e file_content:read.</p>
                                <p v-if="figmaSettingsForm.errors.token" class="mt-1 text-sm text-red-600">{{ figmaSettingsForm.errors.token }}</p>
                            </div>
                            <div
                                v-if="figmaSettingsForm.token_saved && figmaSettingsForm.token_expires_at"
                                :class="[
                                    'rounded-[var(--radius-sm)] border px-4 py-3 text-sm',
                                    figmaSettingsForm.token_days_remaining <= 14
                                        ? 'border-amber-200 bg-amber-50 text-amber-800'
                                        : 'border-gray-100 bg-gray-50 text-gray-600',
                                ]"
                            >
                                Scadenza stimata a 90 giorni dal salvataggio · <strong>{{ dateIt(figmaSettingsForm.token_expires_at) }}</strong>.
                                <span v-if="figmaSettingsForm.token_days_remaining <= 14"> Generane uno nuovo prima della scadenza.</span>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-5" :disabled="figmaSettingsForm.processing">
                            <Save class="h-4 w-4" :stroke-width="1.7" />
                            {{ figmaSettingsForm.processing ? 'Salvataggio...' : 'Salva Figma' }}
                        </button>
                    </form>

                    <div class="app-card">
                        <h3 class="section-title"><span class="section-icon"><RefreshCw class="h-4 w-4" :stroke-width="1.7" /></span>Verifica connessione</h3>
                        <p class="mt-2 text-sm text-gray-500">{{ figmaSettingsForm.token.trim() ? 'Prova il nuovo token senza salvarlo.' : 'Usa il token salvato.' }} Il test verifica la lettura delle cartelle principali del team (folders:read).</p>
                        <p v-if="figmaTestForm.errors.figma_test" class="mt-4 rounded-[var(--radius-sm)] border border-red-100 bg-red-50 px-3 py-2 text-sm text-red-700">{{ figmaTestForm.errors.figma_test }}</p>
                        <button type="button" class="btn btn-outline mt-5" :disabled="figmaTestForm.processing || figmaSettingsForm.processing || (!figmaSettingsForm.token.trim() && !figmaSettingsForm.token_saved)" @click="testFigmaConnection">
                            <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': figmaTestForm.processing }" :stroke-width="1.7" />
                            {{ figmaTestForm.processing ? 'Verifica...' : 'Testa connessione' }}
                        </button>
                    </div>
                </section>

                <section v-else-if="settingsTab === 'github' && isSuperadmin" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <form class="app-card" @submit.prevent="saveGitHubSettings">
                        <h3 class="section-title"><span class="section-icon"><GitBranch class="h-4 w-4" :stroke-width="1.7" /></span>Connessione GitHub</h3>
                        <p class="mt-2 text-sm text-gray-500">Repository di lu3gofficial con Plugin_Wordpress = yes.</p>
                        <div class="mt-5">
                            <label class="block text-sm font-medium text-gray-700">Token GitHub</label>
                            <input v-model="githubSettingsForm.token" type="password" class="form-control" placeholder="Inserisci un token" autocomplete="new-password" />
                            <p v-if="githubSettings?.token_saved" class="mt-1 text-xs font-medium text-emerald-600">Token salvato e cifrato. Inseriscine uno nuovo solo per sostituirlo.</p>
                            <p class="mt-1 text-xs text-gray-500">Permessi: Metadata e Contents in lettura sulle repository, Custom properties in lettura sull’organizzazione.</p>
                            <p v-if="githubSettingsForm.errors.token" class="mt-1 text-sm text-red-600">{{ githubSettingsForm.errors.token }}</p>
                        </div>
                        <button type="submit" class="btn btn-primary mt-5" :disabled="githubSettingsForm.processing"><Save class="h-4 w-4" :stroke-width="1.7" />{{ githubSettingsForm.processing ? 'Salvataggio...' : 'Salva GitHub' }}</button>
                    </form>
                    <div class="app-card">
                        <h3 class="section-title"><span class="section-icon"><RefreshCw class="h-4 w-4" :stroke-width="1.7" /></span>Verifica connessione</h3>
                        <p class="mt-2 text-sm text-gray-500">Controlla l’accesso e il filtro delle repository.</p>
                        <p v-if="githubTestForm.errors.github_test" class="mt-4 text-sm text-red-600">{{ githubTestForm.errors.github_test }}</p>
                        <button type="button" class="btn btn-outline mt-5" :disabled="githubTestForm.processing || !githubSettings?.token_saved" @click="testGitHubConnection"><RefreshCw class="h-4 w-4" :class="{ 'animate-spin': githubTestForm.processing }" :stroke-width="1.7" />{{ githubTestForm.processing ? 'Verifica...' : 'Testa connessione' }}</button>
                    </div>
                </section>

                <section v-else-if="settingsTab === 'airmail' && isSuperadmin" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <form class="app-card" @submit.prevent="saveAirmailSettings">
                        <h3 class="section-title"><span class="section-icon"><Send class="h-4 w-4" :stroke-width="1.7" /></span>Storage Airmail</h3>
                        <p class="mt-2 text-sm text-gray-500">Cloud Storage da 200 GB, separato dai backup. I file saranno salvati nella cartella Airmail.</p>
                        <div class="mt-5">
                            <label class="block text-sm font-medium text-gray-700" for="airmail-password">Password per applicazioni Nextcloud</label>
                            <input id="airmail-password" v-model="airmailSettingsForm.password" type="password" class="form-control mt-1" placeholder="Inserisci la password" autocomplete="new-password" />
                            <p v-if="airmailSettings?.password_saved" class="mt-1 text-xs font-medium text-emerald-600">Accesso salvato e cifrato. Inserisci una nuova password solo per sostituirlo.</p>
                            <p v-if="airmailSettingsForm.errors.password" class="mt-1 text-sm text-red-600">{{ airmailSettingsForm.errors.password }}</p>
                        </div>
                        <button type="submit" class="btn btn-primary mt-5" :disabled="airmailSettingsForm.processing"><Save class="h-4 w-4" :stroke-width="1.7" />{{ airmailSettingsForm.processing ? 'Salvataggio...' : 'Salva accesso' }}</button>
                    </form>
                    <div class="app-card">
                        <h3 class="section-title"><span class="section-icon"><RefreshCw class="h-4 w-4" :stroke-width="1.7" /></span>Verifica connessione</h3>
                        <p class="mt-2 text-sm text-gray-500">Controlla l'accesso allo storage senza modificare i file.</p>
                        <p v-if="airmailTestForm.errors.airmail_test" class="mt-4 text-sm text-red-600">{{ airmailTestForm.errors.airmail_test }}</p>
                        <button type="button" class="btn btn-outline mt-5" :disabled="airmailTestForm.processing || !airmailSettings?.password_saved" @click="testAirmailConnection"><RefreshCw class="h-4 w-4" :class="{ 'animate-spin': airmailTestForm.processing }" :stroke-width="1.7" />{{ airmailTestForm.processing ? 'Verifica...' : 'Testa connessione' }}</button>
                    </div>
                </section>

                <ReportSyncPanel v-else-if="settingsTab === 'report' && isSuperadmin" :configured="reportSettings?.configured" :latest-run="reportSettings?.latestRun" />
                <ApiConnectionsPanel v-else-if="settingsTab === 'api' && isSuperadmin" />
                <GoogleCalendarPanel v-else-if="settingsTab === 'google-calendar' && isSuperadmin" />
                <TeamleaderPanel v-else-if="settingsTab === 'teamleader' && isSuperadmin" />
                <GmailRequestsPanel v-else-if="settingsTab === 'gmail' && isSuperadmin" />

                <section v-else-if="settingsTab === 'backup'" class="grid gap-6 lg:grid-cols-[360px_1fr]">
                    <div class="app-card">
                        <h3 class="section-title"><span class="section-icon"><DatabaseBackup class="h-4 w-4" :stroke-width="1.7" /></span>Backup manuale</h3>
                        <p class="mt-2 text-sm text-gray-500">Crea subito un dump SQL ripristinabile del database attuale.</p>
                        <button type="button" class="btn btn-primary mt-5" @click="runBackup">
                            <DatabaseBackup class="h-4 w-4" :stroke-width="1.7" />
                            Crea backup ora
                        </button>
                        <div class="mt-6 rounded-[var(--radius-sm)] border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                            <div class="font-semibold text-gray-900 dark:text-white">Automatici attivi</div>
                            <div class="mt-2 space-y-1">
                                <p>Settimanale: lunedì alle 03:00.</p>
                                <p>Mensile: giorno 1 alle 03:30.</p>
                                <p>Retention: massimo 2 settimanali e 2 mensili.</p>
                            </div>
                        </div>
                    </div>

                    <div class="app-card">
                        <h3 class="section-title"><span class="section-icon"><Clock class="h-4 w-4" :stroke-width="1.7" /></span>Storico backup</h3>
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-3 text-left font-semibold text-gray-600">Data</th>
                                        <th class="px-3 py-3 text-left font-semibold text-gray-600">Tipo</th>
                                        <th class="px-3 py-3 text-left font-semibold text-gray-600">Stato</th>
                                        <th class="px-3 py-3 text-left font-semibold text-gray-600">Tabelle</th>
                                        <th class="px-3 py-3 text-left font-semibold text-gray-600">Dimensione</th>
                                        <th class="px-3 py-3 text-right font-semibold text-gray-600">Azioni</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="run in backupRuns || []" :key="run.id">
                                        <td class="px-3 py-3">{{ dateIt(run.started_at) }}</td>
                                        <td class="px-3 py-3">{{ backupFrequencyLabel(run.frequency) }}</td>
                                        <td class="px-3 py-3">
                                            <span :class="['rounded-full px-2 py-1 text-xs font-semibold', backupStatusClass(run.status)]">
                                                {{ backupStatusLabel(run.status) }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-3">{{ run.tables_count || '-' }}</td>
                                        <td class="px-3 py-3">{{ fileSize(run.size_bytes) }}</td>
                                        <td class="px-3 py-3">
                                            <div class="flex justify-end gap-1">
                                            <button
                                                type="button"
                                                :class="['icon-btn', run.restorable ? 'restore-backup-button' : '']"
                                                :disabled="!run.restorable"
                                                :title="run.restorable ? 'Ripristina backup' : 'File backup non disponibile'"
                                                :aria-label="run.restorable ? 'Ripristina backup' : 'File backup non disponibile'"
                                                @click="openRestoreBackup(run)"
                                            >
                                                <RotateCcw class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button
                                                type="button"
                                                class="icon-btn text-red-600 hover:bg-red-50 hover:text-red-500"
                                                title="Elimina backup"
                                                aria-label="Elimina backup"
                                                @click="removeBackup(run)"
                                            >
                                                <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!(backupRuns || []).length">
                                        <td colspan="6" class="px-3 py-8 text-center text-gray-500">Nessun backup registrato.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section v-else-if="settingsTab === 'ruoli'" class="app-card">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="section-title"><span class="section-icon"><ShieldCheck class="h-4 w-4" :stroke-width="1.7" /></span>Matrice permessi</h3>
                            <p class="mt-2 text-sm text-gray-500">Configura le capacità associate ai quattro ruoli della piattaforma.</p>
                        </div>
                        <button type="button" class="btn btn-primary" :disabled="rolePermissionsSaving" @click="saveRolePermissions">
                            <Save class="h-4 w-4" :stroke-width="1.7" />
                            {{ rolePermissionsSaving ? 'Salvataggio...' : 'Salva permessi' }}
                        </button>
                    </div>
                    <div class="mt-6 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-4">
                            <p class="font-semibold text-gray-900">Superadmin</p>
                            <p class="mt-1 text-sm leading-6 text-gray-500">Controllo completo, impostazioni, ruoli, log e gestione degli utenti.</p>
                        </div>
                        <div class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-4">
                            <p class="font-semibold text-gray-900">Manager</p>
                            <p class="mt-1 text-sm leading-6 text-gray-500">Gestione operativa limitata ai permessi assegnati dalla matrice.</p>
                        </div>
                        <div class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-4">
                            <p class="font-semibold text-gray-900">Dipendente</p>
                            <p class="mt-1 text-sm leading-6 text-gray-500">Operatività personale, dati propri e risorse aziendali autorizzate.</p>
                        </div>
                        <div class="rounded-[var(--radius-sm)] border border-gray-100 bg-gray-50/60 p-4">
                            <p class="font-semibold text-gray-900">Cliente</p>
                            <p class="mt-1 text-sm leading-6 text-gray-500">Accesso alle sole aree e attività in cui è direttamente coinvolto.</p>
                        </div>
                    </div>
                    <p class="mt-4 text-sm text-gray-500">La matrice abilita aree e azioni. Assegnazioni, proprietà dei dati e contenuti sensibili continuano ad applicare i controlli sul singolo elemento.</p>
                    <div class="mt-6 overflow-x-auto rounded-[var(--radius-sm)] border border-gray-100">
                        <table class="min-w-[780px] w-full divide-y divide-gray-100 text-sm">
                            <thead class="bg-gray-50/80">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold text-gray-600">Permesso</th>
                                    <th v-for="role in rolePermissionMatrix?.roles || []" :key="role" class="px-4 py-3 text-center font-semibold text-gray-600">{{ roleLabels[role] }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="permission in rolePermissionMatrix?.permissions || []" :key="permission.key" class="hover:bg-gray-50/70">
                                    <td class="px-4 py-3">
                                        <span class="block text-xs font-semibold uppercase text-gray-400">{{ permission.group }}</span>
                                        <span class="font-medium text-gray-800">{{ permission.label }}</span>
                                    </td>
                                    <td v-for="role in rolePermissionMatrix?.roles || []" :key="`${role}-${permission.key}`" class="px-4 py-3 text-center">
                                        <input
                                            type="checkbox"
                                            class="h-4 w-4 rounded border-gray-300 text-[hsl(var(--primary-app))] focus:ring-[hsl(var(--primary-app)/0.25)]"
                                            :checked="rolePermissionChecked(role, permission.key)"
                                            :disabled="role === 'superadmin' || (permission.managerOnly && role !== 'admin')"
                                            @change="setRolePermission(role, permission.key, $event.target.checked)"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-else-if="settingsTab === 'sezioni'" class="app-card">
                    <h3 class="section-title"><span class="section-icon"><PanelsTopLeft class="h-4 w-4" :stroke-width="1.7" /></span>Disponibilità delle sezioni</h3>
                    <label v-if="isSuperadmin" class="mt-5 flex items-center gap-3 border-b border-gray-100 pb-5 text-sm font-medium text-gray-900">
                        <input type="checkbox" :checked="testingSitesManagersEnabled" class="rounded border-gray-300 text-[hsl(var(--primary-app))]" @change="router.put(route('settings.testing-sites.update'), { managers_enabled: $event.target.checked }, { preserveScroll: true })" />
                        Consenti ai manager l'accesso a Gestione siti di test
                    </label>
                    <p class="mt-2 text-sm text-gray-500">Quando disattivi una sezione, Dipendenti e Clienti non la vedono e non possono aprirla, neppure con un link diretto. Manager e Superadmin mantengono l'accesso per lavorarci.</p>
                    <div v-for="group in ['Menu', 'Aggiornamenti', 'Amministrazione']" :key="group" class="mt-6">
                        <h4 class="mb-2 text-xs font-semibold uppercase text-gray-500">{{ group }}</h4>
                        <div class="divide-y divide-gray-100 rounded-[var(--radius-sm)] border border-gray-100">
                            <div v-for="item in (sectionAvailability || []).filter((entry) => entry.group === group)" :key="item.key" class="flex min-h-14 items-center justify-between gap-4 px-4 py-3">
                                <div class="min-w-0">
                                    <p class="font-medium text-gray-900">{{ item.label }}</p>
                                    <p class="text-xs" :class="item.enabled ? 'text-emerald-700' : 'text-amber-700'">{{ item.enabled ? 'Disponibile' : 'Temporaneamente sospesa' }}</p>
                                </div>
                                <button type="button" role="switch" :aria-checked="item.enabled" :aria-label="`${item.enabled ? 'Disattiva' : 'Attiva'} ${item.label}`" :disabled="sectionSwitchSaving !== null" :class="['relative h-6 w-11 shrink-0 rounded-full transition-colors disabled:opacity-50', item.enabled ? 'bg-blue-600' : 'bg-gray-300']" @click="updateSectionVisibility(item)">
                                    <span :class="['absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform', item.enabled ? 'translate-x-5' : 'translate-x-0']" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-else-if="settingsTab === 'log'" class="app-card">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="section-title"><span class="section-icon"><FileText class="h-4 w-4" :stroke-width="1.7" /></span>Log attività</h3>
                            <p class="mt-2 text-sm text-gray-500">Ultime 50 operazioni importanti. Lo storico completo viene conservato ed è esportabile per intervallo.</p>
                        </div>
                        <div class="flex flex-wrap items-end gap-2">
                            <div><label class="mb-1 block text-xs font-semibold text-gray-500">Dal</label><AppDateInput v-model="auditFrom" /></div>
                            <div><label class="mb-1 block text-xs font-semibold text-gray-500">Al</label><AppDateInput v-model="auditTo" /></div>
                            <div class="min-w-40"><label class="mb-1 block text-xs font-semibold text-gray-500">Area</label><AppSelect v-model="auditArea" :options="[{ value: '', label: 'Tutte' }, ...(auditAreas || []).map((area) => ({ value: area, label: auditAreaLabel({ area }) }))]" /></div>
                            <div class="min-w-44"><label class="mb-1 block text-xs font-semibold text-gray-500">Utente</label><AppSelect v-model="auditUser" :options="[{ value: '', label: 'Tutti' }, ...(users || []).map((user) => ({ value: user.id, label: user.name }))]" searchable /></div>
                            <div class="min-w-36"><label class="mb-1 block text-xs font-semibold text-gray-500">Esito</label><AppSelect v-model="auditResult" :options="[{ value: '', label: 'Tutti' }, { value: 'success', label: 'Riuscite' }, { value: 'error', label: 'Errori e negate' }]" /></div>
                            <button type="button" class="btn btn-outline" @click="applyAuditFilters">Filtra</button>
                            <a :href="auditDownloadUrl" class="btn btn-outline">Scarica log</a>
                        </div>
                    </div>
                    <div class="mt-6 overflow-x-auto rounded-[var(--radius-sm)] border border-gray-100">
                        <table class="min-w-[760px] w-full divide-y divide-gray-100 text-sm">
                            <thead class="bg-gray-50/80"><tr>
                                <th class="px-4 py-3 text-left font-semibold text-gray-600">Quando</th><th class="px-4 py-3 text-left font-semibold text-gray-600">Attività</th><th class="px-4 py-3 text-left font-semibold text-gray-600">Area</th><th class="px-4 py-3 text-left font-semibold text-gray-600">Esito</th>
                            </tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="log in auditLogs || []" :key="log.id" class="hover:bg-gray-50/70">
                                    <td class="whitespace-nowrap px-4 py-3.5"><span class="block font-medium text-gray-700">{{ auditDateLabel(log.created_at) }}</span><span class="mt-0.5 block font-mono text-[11px] text-gray-400">{{ log.ip_address || 'IP non disponibile' }}</span></td>
                                    <td class="px-4 py-3.5" :title="log.route_name || ''">
                                        <span class="block font-semibold text-gray-900">{{ log.user_name || 'Sistema' }}</span>
                                        <span class="mt-0.5 block text-xs text-gray-500">{{ auditActivityText(log) }} · {{ roleLabels[log.user_role] || log.user_role || 'Sistema' }}</span>
                                        <details v-if="auditPermissions(log).length || auditChanges(log).length || log.related_request_id || log.reason || log.failure_type" class="mt-2 text-xs text-gray-600">
                                            <summary class="w-fit cursor-pointer font-semibold text-[hsl(var(--primary-app))]">Dettagli</summary>
                                            <p v-if="auditPermissions(log).length" class="mt-1">Permessi usati: {{ auditPermissions(log).join(', ') }}</p>
                                            <p v-if="log.related_request_id" class="mt-1">Richiesta: <span class="font-mono">{{ log.related_request_id }}</span><span v-if="log.request_user_name"> · {{ log.request_user_name }}</span></p>
                                            <p v-if="log.reviewed_by" class="mt-1">Approvazione: {{ users?.find((user) => user.id === log.reviewed_by)?.name || log.reviewed_by }}</p>
                                            <p v-if="log.reason" class="mt-1">Motivazione: {{ log.reason }}</p>
                                            <p v-if="log.failure_type" class="mt-1">Errore: {{ log.failure_type }}</p>
                                            <p v-for="change in auditChanges(log)" :key="change.field" class="mt-1 break-all">
                                                {{ auditFieldLabel(change.field) }}: {{ auditValue(change.before) }} → {{ auditValue(change.after) }}
                                            </p>
                                        </details>
                                    </td>
                                    <td class="px-4 py-3.5"><span class="inline-flex rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">{{ auditAreaLabel(log) }}</span></td>
                                    <td class="px-4 py-3.5"><span :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold', Number(log.status_code) < 400 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700']"><span :class="['h-1.5 w-1.5 rounded-full', Number(log.status_code) < 400 ? 'bg-emerald-500' : 'bg-red-500']"></span>{{ Number(log.status_code) < 400 ? 'Riuscita' : Number(log.status_code) === 403 ? 'Negata' : 'Errore' }} <span class="font-normal opacity-70">{{ log.status_code }}</span></span></td>
                                </tr>
                                <tr v-if="!(auditLogs || []).length"><td colspan="4" class="px-4 py-10 text-center text-gray-500">Nessun log disponibile.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-else class="space-y-4">
                    <div class="flex justify-end">
                        <button v-if="canCreate" type="button" class="btn btn-primary" @click="openCreate()">
                            <Plus class="h-4 w-4" :stroke-width="1.7" />
                            Aggiungi servizio
                        </button>
                    </div>

                    <section class="surface overflow-hidden">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold text-gray-600">Servizio</th>
                                    <th class="px-4 py-3 text-left font-semibold text-gray-600">Stato</th>
                                    <th class="px-4 py-3 text-left font-semibold text-gray-600">Colore</th>
                                    <th class="px-4 py-3 text-right font-semibold text-gray-600">Azioni</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="row in rows" :key="row.id">
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ row.name }}</td>
                                    <td class="px-4 py-3">{{ row.active ? 'Attivo' : 'Disattivo' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center gap-2">
                                            <span class="h-3 w-3 rounded-full ring-1 ring-gray-200" :style="{ backgroundColor: row.color || '#64748b' }"></span>
                                            {{ row.color || '-' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="icon-btn" title="Modifica servizio" :aria-label="`Modifica ${row.name}`" @click="editRow(row)">
                                                <Pencil class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                            <button type="button" class="icon-btn text-red-600 hover:bg-red-50 hover:text-red-500" title="Elimina servizio" :aria-label="`Elimina ${row.name}`" @click="remove(row)">
                                                <Trash2 class="h-4 w-4" :stroke-width="1.7" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                </section>
            </div>
        </div>


        <div v-else-if="isUpdatesSection" class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-6 px-4 sm:px-6 lg:px-8">
                <div class="app-card">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="section-title">
                                <span class="section-icon"><RefreshCw class="h-4 w-4" :stroke-width="1.7" /></span>
                                {{ updateRows.length }} clienti
                            </h3>
                            <p class="mt-1 text-sm text-gray-500">Clienti con il servizio {{ serviceName }} attivo.</p>
                        </div>
                    </div>

                    <div v-if="updateRows.length" class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Cliente</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Ultimo aggiornamento</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Note</th>
                                    <th v-if="showUpdateReport" class="px-3 py-3 text-left font-semibold text-gray-600">Report</th>
                                    <th v-if="showUpdateNewsletter" class="px-3 py-3 text-left font-semibold text-gray-600">Cadenza</th>
                                    <th v-if="showUpdateNewsletter" class="px-3 py-3 text-left font-semibold text-gray-600">Contatto</th>
                                    <th class="px-3 py-3 text-left font-semibold text-gray-600">Responsabile</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="row in updateRows" :key="`${row.client_id}-${row.id || 'new'}`" class="hover:bg-gray-50">
                                    <td class="px-3 py-3">
                                        <Link :href="route('clients.show', row.client_id)" class="font-medium text-gray-900 hover:text-indigo-600">
                                            {{ row.client_name }}
                                        </Link>
                                    </td>
                                    <td class="px-3 py-3">
                                        <Link v-if="row.last_task_id" :href="route('tasks.show', row.last_task_id)" class="hover:text-indigo-600">
                                            <span class="block max-w-[280px] truncate text-sm font-medium text-gray-800">{{ row.last_task_title }}</span>
                                            <span class="text-xs text-gray-500">{{ dateIt(row.last_task_updated_at) }}</span>
                                        </Link>
                                        <span v-else class="text-xs italic text-gray-500">Nessun aggiornamento</span>
                                    </td>
                                    <td class="px-3 py-3">
                                        <input
                                            :value="draftValue(row, 'notes')"
                                            class="form-control mt-0 min-w-[260px]"
                                            placeholder="Aggiungi note..."
                                            @input="setDraftValue(row, 'notes', $event.target.value)"
                                            @blur="saveDraftField(row, 'notes')"
                                        />
                                    </td>
                                    <td v-if="showUpdateReport" class="px-3 py-3">
                                        <div class="flex min-w-[220px] flex-col gap-1">
                                            <input
                                                :value="draftValue(row, 'report_url')"
                                                class="form-control mt-0"
                                                placeholder="https://..."
                                                type="url"
                                                @input="setDraftValue(row, 'report_url', $event.target.value)"
                                                @blur="saveDraftField(row, 'report_url')"
                                            />
                                            <a v-if="row.report_url" :href="row.report_url" target="_blank" rel="noreferrer" class="inline-flex items-center gap-1 truncate text-xs text-indigo-600 hover:text-indigo-500">
                                                <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.7" />
                                                Apri report
                                            </a>
                                        </div>
                                    </td>
                                    <td v-if="showUpdateNewsletter" class="px-3 py-3">
                                        <AppSelect
                                            :model-value="draftValue(row, 'cadence')"
                                            class="min-w-[150px]"
                                            :options="updateCadenceOptions"
                                            @change="(value) => { setDraftValue(row, 'cadence', value); saveServiceUpdateInline(row, { cadence: value || null }); }"
                                        />
                                    </td>
                                    <td v-if="showUpdateNewsletter" class="px-3 py-3">
                                        <input
                                            :value="draftValue(row, 'contact')"
                                            class="form-control mt-0 min-w-[180px]"
                                            placeholder="Nome / email..."
                                            @input="setDraftValue(row, 'contact', $event.target.value)"
                                            @blur="saveDraftField(row, 'contact')"
                                        />
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="flex min-w-[200px] items-center gap-2">
                                            <AppSelect
                                                :model-value="draftValue(row, 'responsible_user_id')"
                                                :options="namedOptions(users, { value: '', label: 'Nessuno' })"
                                                searchable
                                                @change="(value) => { setDraftValue(row, 'responsible_user_id', value); saveServiceUpdateInline(row, { responsible_user_id: value || null }); }"
                                            />
                                            <span v-if="savingUpdateKeys.includes(updateRowKey(row))" class="inline-flex shrink-0 items-center gap-1 text-xs text-indigo-500">
                                                <Save class="h-3.5 w-3.5" :stroke-width="1.7" />
                                                Salvo...
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-else class="rounded-md border border-dashed border-gray-300 bg-white px-5 py-12 text-center text-sm text-gray-500">
                        Nessun cliente con questo servizio attivo.
                    </div>
                </div>
            </div>
        </div>

        <div v-else class="py-8">
            <div class="mx-auto max-w-[1600px] space-y-4 px-4 sm:px-6 lg:px-8">
                <div v-if="canCreate" class="flex justify-end">
                    <button type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500" @click="openCreate()">
                        {{ createButtonLabel }}
                    </button>
                </div>

                <div class="grid gap-6 lg:grid-cols-1">
                <section v-if="false" class="rounded bg-white p-5 shadow-sm">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="font-semibold text-gray-900">{{ editing ? 'Modifica' : 'Nuovo' }}</h3>
                        <button v-if="editing" type="button" class="text-sm text-gray-500 hover:text-gray-800" @click="resetForm">Annulla</button>
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <div v-for="field in fields" :key="field.name">
                            <label class="block text-sm font-medium text-gray-700">{{ field.label }}</label>

                            <textarea
                                v-if="field.type === 'textarea'"
                                v-model="form[field.name]"
                                rows="4"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />

                            <AppSelect
                                v-else-if="['select', 'client', 'project', 'service'].includes(field.type)"
                                v-model="form[field.name]"
                                :options="fieldSelectOptions(field)"
                                placeholder="Seleziona"
                                searchable
                            />

                            <div v-else-if="field.type === 'user'" class="mt-2 flex flex-wrap gap-2">
                                <button
                                    v-if="!field.required"
                                    type="button"
                                    :class="personAvatarClass(!form[field.name])"
                                    aria-label="Nessuna persona"
                                    title="Nessuna persona"
                                    @click="form[field.name] = ''"
                                >
                                    <span class="text-xs font-semibold">-</span>
                                </button>
                                <button
                                    v-for="user in users"
                                    :key="`${field.name}-${user.id}`"
                                    type="button"
                                    :class="personAvatarClass(form[field.name] === user.id)"
                                    :aria-pressed="form[field.name] === user.id"
                                    :aria-label="`Seleziona ${user.name || user.email}`"
                                    :title="user.name || user.email"
                                    @click="form[field.name] = user.id"
                                >
                                    <UserAvatar :user="user" size="md" />
                                </button>
                            </div>

                            <label v-else-if="field.type === 'checkbox'" class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                <input v-model="form[field.name]" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                                Attivo
                            </label>

                            <input
                                v-else
                                v-model="form[field.name]"
                                :type="field.type"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                :required="field.required"
                            />

                            <div v-if="form.errors[field.name]" class="mt-1 text-sm text-red-600">{{ form.errors[field.name] }}</div>
                        </div>

                        <button
                            type="submit"
                            class="inline-flex w-full justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50"
                            :disabled="form.processing"
                        >
                            {{ editing ? 'Salva modifiche' : 'Crea' }}
                        </button>
                    </form>
                </section>

                <section :class="['overflow-hidden rounded bg-white shadow-sm', canWrite ? '' : 'lg:col-span-2']">
                    <div v-if="page.props.flash?.status" class="border-b border-green-100 bg-green-50 px-4 py-3 text-sm text-green-700">
                        {{ page.props.flash.status }}
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th v-for="column in columns" :key="column" class="px-4 py-3 text-left font-semibold text-gray-600">
                                        {{ displayColumn(column) }}
                                    </th>
                                    <th v-if="canWrite" class="px-4 py-3 text-right font-semibold text-gray-600">Azioni</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                <tr v-for="row in rows" :key="row.id">
                                    <td v-for="column in columns" :key="column" class="max-w-xs truncate px-4 py-3 text-gray-800">
                                        <Link
                                            v-if="column === columns[0] && showRoute(row)"
                                            :href="showRoute(row)"
                                            class="font-medium text-indigo-600 hover:text-indigo-500"
                                        >
                                            {{ displayValue(row[column]) }}
                                        </Link>
                                        <span v-else>{{ displayValue(row[column]) }}</span>
                                    </td>
                                    <td v-if="canWrite" class="whitespace-nowrap px-4 py-3 text-right">
                                        <Link v-if="showRoute(row)" :href="showRoute(row)" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">Apri</Link>
                                        <button v-else type="button" class="text-sm font-medium text-indigo-600 hover:text-indigo-500" @click="editRow(row)">Modifica</button>
                                        <button v-if="canDeleteRow(row)" type="button" class="ml-4 text-sm font-medium text-red-600 hover:text-red-500" @click="remove(row)">Elimina</button>
                                    </td>
                                </tr>
                                <tr v-if="!rows.length">
                                    <td :colspan="columns.length + (canWrite ? 1 : 0)" class="px-4 py-8 text-center text-gray-500">
                                        Nessun dato presente.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.project-client-pulse {
    position: relative;
}

.project-client-pulse::after {
    animation: project-client-soft-ring 2.8s ease-in-out infinite;
    border-radius: inherit;
    content: '';
    inset: -2px;
    opacity: 0.72;
    pointer-events: none;
    position: absolute;
    transition: opacity 180ms ease, inset 180ms ease;
}

.project-preview-card:hover .project-client-pulse::after {
    opacity: 1;
    inset: -3px;
}

@keyframes project-client-soft-ring {
    0% {
        box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.12);
    }
    50% {
        box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.24);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.12);
    }
}
</style>
