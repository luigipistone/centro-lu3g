<?php

namespace App\Http\Controllers;

use App\Services\MonitoringAccess;
use App\Services\MonitoringCapture;
use App\Services\MonitoringRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class MonitoringController extends Controller
{
    public function __construct(private MonitoringAccess $access, private MonitoringRecords $records) {}

    public function openapi()
    {
        $schemas = [];
        $paths = [];
        $responses = ['401' => ['description' => 'Token non valido'], '403' => ['description' => 'Scope mancante'], '404' => ['description' => 'Risorsa inesistente o fuori ambito'], '422' => ['description' => 'Parametri non validi'], '429' => ['description' => 'Limite richieste superato']];
        $nullableString = ['type' => 'string', 'nullable' => true];
        $nullableBoolean = ['type' => 'boolean', 'nullable' => true];
        $itemProperties = [
            'entity_type' => ['type' => 'string', 'enum' => MonitoringAccess::MODULES],
            'entity_id' => ['type' => 'string'],
            'title' => $nullableString, 'client_id' => $nullableString, 'project_id' => $nullableString,
            'status' => $nullableString, 'priority' => $nullableString, 'due_at' => $nullableString,
            'assigned_to_me' => $nullableBoolean, 'followed_by_me' => $nullableBoolean,
            'blocked' => $nullableBoolean, 'blocker_reason' => $nullableString, 'last_activity_at' => $nullableString,
            'url' => $nullableString, 'details' => ['type' => 'object', 'description' => 'Proiezione specifica del modulo; vedere la tabella campi nel portale.', 'additionalProperties' => true],
        ];
        $schemas['MonitoringItem'] = ['type' => 'object', 'required' => array_keys($itemProperties), 'properties' => $itemProperties];
        $schemas['MonitoringEvent'] = ['type' => 'object', 'required' => ['entity_type', 'entity_id', 'event_id', 'event_type', 'changed_at', 'changed_fields'], 'properties' => $itemProperties + ['event_id' => ['type' => 'string'], 'event_type' => ['type' => 'string'], 'changed_at' => ['type' => 'string', 'format' => 'date-time'], 'changed_fields' => ['type' => 'array', 'items' => ['type' => 'string']]]];
        $schemas['MonitoringEnvelope'] = ['type' => 'object', 'required' => ['schema_version', 'generated_at', 'timezone', 'next_cursor', 'has_more', 'data'], 'properties' => [
            'schema_version' => ['type' => 'string', 'enum' => ['1.0']],
            'generated_at' => ['type' => 'string', 'format' => 'date-time'],
            'timezone' => ['type' => 'string', 'enum' => ['Europe/Rome']],
            'next_cursor' => ['type' => 'string', 'nullable' => true],
            'events_cursor' => ['type' => 'string', 'nullable' => true],
            'has_more' => ['type' => 'boolean'],
            'data' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
        ]];
        foreach (['snapshot', 'events', 'health', 'items/{type}/{id}'] as $endpoint) {
            $schemaName = match ($endpoint) { 'events' => 'MonitoringEventsEnvelope', 'health' => 'MonitoringEnvelope', default => 'MonitoringItemsEnvelope' };
            if ($schemaName !== 'MonitoringEnvelope') {
                $schemas[$schemaName] = $schemas['MonitoringEnvelope'];
                $schemas[$schemaName]['properties']['data']['items'] = ['$ref' => '#/components/schemas/'.($endpoint === 'events' ? 'MonitoringEvent' : 'MonitoringItem')];
            }
            $params = [];
            $fields = match ($endpoint) {
                'snapshot' => ['parent_client_id','section_id','recurring','service_id','q', 'person', 'period', 'parent_id', 'task_id', 'modules', 'from', 'to', 'strict_period', 'limit', 'cursor', 'status', 'priority', 'client_id', 'project_id', 'updated_since', 'assigned_to_me', 'followed_by_me'],
                'events' => ['modules', 'cursor', 'limit'], 'health' => ['modules'], default => [],
            };
            foreach ($fields as $field) {
                $schema = match ($field) {
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    'from', 'to' => ['type' => 'string', 'format' => 'date'],
                    'updated_since' => ['type' => 'string', 'format' => 'date-time'],
                    'assigned_to_me', 'followed_by_me', 'strict_period', 'recurring' => ['type' => 'integer', 'enum' => [0, 1]],
                    default => ['type' => 'string'],
                };
                $params[] = ['name' => $field, 'in' => 'query', 'schema' => $schema];
            }
            if (str_starts_with($endpoint, 'items')) foreach (['type', 'id'] as $field) $params[] = ['name' => $field, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
            $paths['/monitoring/'.$endpoint]['get'] = ['summary' => 'Monitoraggio Dotta: '.$endpoint, 'description' => 'Richiede monitoring:read e scope dei moduli dedicati. Vedi /developers/monitoring per limiti e configurazione.', 'tags' => ['Monitoraggio'], 'parameters' => $params, 'responses' => ['200' => ['description' => 'Dati autorizzati', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schemaName]]]], '410' => ['description' => 'Cursore non valido'], '503' => ['description' => 'Fonte non inizializzata']] + $responses];
        }
        return response()->json(['openapi' => '3.0.3', 'info' => ['title' => 'Centro Monitoring', 'version' => '1.0'], 'servers' => [['url' => 'https://centro.lu3g.com/api/v1']], 'security' => [['bearerAuth' => []]], 'paths' => $paths, 'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']], 'schemas' => $schemas]]);
    }

    private function captureSource(\App\Models\ApiConnection $c, string $user): array
    {
        if (!$c instanceof \App\Models\AiMonitoringContext) return [$c->id, MonitoringCapture::fingerprint($c,$user), MonitoringCapture::fingerprint($c,$user)];
        $access=app(\App\Services\AiMonitoringAccess::class);
        $shared=$access->captureContext($c);
        return [$c->capture_id, $shared ? MonitoringCapture::fingerprint($shared,$user) : '', $access->fingerprint($c)];
    }

    private function envelope(array $data, ?string $cursor = null): array
    {
        return ['schema_version' => '1.0', 'generated_at' => now()->utc()->toIso8601String(), 'timezone' => 'Europe/Rome', 'next_cursor' => $cursor, 'has_more' => $cursor !== null, 'data' => $data];
    }

    public function snapshot(Request $r)
    {
        [$c, $user] = $this->access->context($r);
        [$captureId,$captureFingerprint,$bindingFingerprint]=$this->captureSource($c,$user);
        $filters = $r->validate([
            'parent_client_id'=>'sometimes|uuid', 'section_id'=>'sometimes|uuid', 'service_id' => 'sometimes|uuid', 'recurring' => 'sometimes|boolean', 'period' => 'sometimes|in:active,due', 'person' => 'sometimes|string|min:2|max:120',
            'parent_id' => 'sometimes|uuid', 'task_id' => 'sometimes|uuid', 'q' => 'sometimes|string|min:2|max:120', 'strict_period' => 'sometimes|boolean', 'modules' => 'sometimes|string|max:1000', 'from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d'.($r->filled('from') ? '|after_or_equal:from' : ''), 'limit' => 'sometimes|integer|min:1|max:100', 'cursor' => 'sometimes|string|max:4096', 'status' => 'sometimes|string|max:40', 'priority' => 'sometimes|string|max:40', 'client_id' => 'sometimes|uuid', 'project_id' => 'sometimes|uuid', 'updated_since' => 'sometimes|date', 'assigned_to_me' => 'sometimes|boolean', 'followed_by_me' => 'sometimes|boolean']);
        $modules = $this->access->modules($r, $c, $allowed);
        $limit = (int) ($filters['limit'] ?? 100);
        $legacyFilters = array_diff_key($filters, ['cursor' => true]);
        // GET parameters arrive as strings, MCP arguments as typed JSON.
        foreach (['limit', 'recurring', 'assigned_to_me', 'followed_by_me', 'strict_period'] as $field) {
            if (isset($filters[$field])) $filters[$field] = (string) (int) $filters[$field];
        }
        $fingerprint = hash('sha256', json_encode([$bindingFingerprint, array_diff_key($filters, ['cursor' => true])]));
        $state = DB::table('monitoring_capture_states')->where('connection_id', $captureId)->where('fingerprint', $captureFingerprint)->first();
        $watermark = $state ? Crypt::encryptString(json_encode(['binding' => hash('sha256', json_encode([$bindingFingerprint, $modules, $state->generation])), 'after' => (int) DB::table('monitoring_events')->where('connection_id', $captureId)->max('id')])) : null;
        // Local rows may still exist when an upstream sync is unavailable.
        $external = array_intersect($modules, ['drive','requests','unlinked_requests','calendar']);
        $sources = $external ? app(\App\Services\MonitoringHealth::class)->sources($external, $user) : [];
        $position = [0, ''];
        if ($r->filled('cursor')) {
            try { $decoded = Crypt::decryptString($r->query('cursor')); $payload = json_decode($decoded, true); } catch (\Throwable) { abort(410); }
            $legacyFingerprint = hash('sha256', json_encode([$bindingFingerprint, $legacyFilters]));
            abort_unless(in_array($payload['fingerprint'] ?? null, [$fingerprint, $legacyFingerprint], true), 410);
            $position = $payload['position'];
            $watermark = $payload['watermark'] ?? null;
        }
        if (array_intersect($modules, MonitoringAccess::LIVE)) {
            abort_if(count($modules) !== 1, 422);
            [$rows, $after] = app(\App\Services\MonitoringAttendance::class)->page(
                $c, $modules[0], $filters, $position[1], in_array('closures', $allowed, true)
            );
            $cursor = $after === null ? null : Crypt::encryptString(json_encode(['fingerprint' => $fingerprint, 'position' => [0, $after]]));
            return response()->json($this->envelope($rows, $cursor) + ['events_cursor' => null, 'sources' => []]);
        }
        $data = [];
        $next = null;
        foreach ($modules as $i => $module) {
            if ($i < $position[0]) continue;
            $q = $this->records->query($c, $module);
            if (isset($filters['parent_client_id'])) {
                if ($module !== 'clients') continue;
                $q->whereIn('parent_client_id', $this->records->query($c,'clients')
                    ->where('id',$filters['parent_client_id'])->select('id'));
            }
            if (isset($filters['section_id'])) {
                abort_unless(in_array('project_sections',$allowed,true),403);
                if (!in_array($module,['tasks','calendar','subtasks'],true)) continue;
                $q->whereIn('project_section_id', $this->records->query($c,'project_sections')
                    ->whereColumn('project_sections.project_id','tasks.project_id')
                    ->where('id',$filters['section_id'])->select('id'));
            }
            if (isset($filters['service_id'])) {
                abort_unless(in_array('editorial',$allowed,true) && isset($filters['client_id']),403);
                $q->whereIn('service_id', $this->records->query($c,'editorial')
                    ->where('client_id',$filters['client_id'])->select('service_id'));
                if (!in_array($module, ['projects','editorial','tasks','ongoing','calendar','subtasks'], true)) continue;
                $q->where('service_id', $filters['service_id']);
            }
            if (isset($filters['recurring'])) {
                if (!in_array($module, ['tasks','ongoing','calendar','subtasks'], true)) continue;
                $q->where('recurring_enabled', (bool) $filters['recurring']);
            }
            $task = in_array($module, ['tasks', 'calendar', 'ongoing', 'subtasks'], true);
            if (isset($filters['parent_id'])) {
                if (!$task) continue;
                $q->where('parent_task_id', $filters['parent_id']);
            }
            if (isset($filters['task_id'])) {
                if (!in_array($module, ['drive','comments','requests','unlinked_requests','notifications'], true)) continue;
                $q->where('task_id', $filters['task_id']);
            }
            if (isset($filters['person'])) {
                $people = app(\App\Services\CommonApiAccess::class)->constrain(DB::table('users'), $c, 'users', 'id');
                if (MonitoringAccess::role($user) !== 'superadmin') $people->where('id', $user);
                \App\Support\TextSearch::apply($people, ['id','name'], $filters['person']);
                if ($task) {
                    $q->whereIn('id', DB::table('task_assignees')->whereIn('user_id', $people->select('id'))->select('task_id'));
                } else {
                    $column = match ($module) {
                        'team_directory' => 'id', 'editorial' => 'responsible_user_id',
                        'availability', 'comments', 'notifications' => 'user_id', 'inventory' => 'assigned_user_id',
                        default => null,
                    };
                    if (!$column) continue;
                    $q->whereIn($column, $people->select('id'));
                }
            }
            if (isset($filters['q'])) $this->records->search($q, $module, $filters['q']);
            foreach (['status', 'priority', 'client_id', 'project_id'] as $field) {
                if (!isset($filters[$field])) continue;
                if ($field === 'project_id' && $module === 'drive') {
                    $q->where('project_id', $filters[$field]);
                } elseif ($field === 'client_id' && $task) {
                    $q->where(fn ($related) => $related->where('client_id', $filters[$field])
                        ->orWhere(fn ($inherited) => $inherited->whereNull('client_id')->whereIn('project_id', DB::table('projects')->where('client_id', $filters[$field])->select('id'))));
                } elseif ($field === 'client_id' && in_array($module, ['project_files', 'project_sections'], true)) {
                    $q->whereIn('project_id', DB::table('projects')->where('client_id', $filters[$field])->select('id'));
                } elseif ($field === 'project_id' && $module === 'projects') {
                    $q->where('id', $filters[$field]);
                } elseif ($field === 'project_id' && in_array($module, ['project_files', 'project_sections'], true)) {
                    $q->where('project_id', $filters[$field]);
                } elseif ($field === 'status' && $module === 'clients' && in_array($filters[$field], ['active','archived'], true)) {
                    $q->where('active', $filters[$field] === 'active');
                } elseif ($task || ($module === 'projects' && in_array($field, ['status', 'client_id'])) || (in_array($module, ['airmail', 'video', 'smtp', 'smtp_tests', 'testing_sites', 'report_sync', 'backups', 'ai_agency', 'wordpress', 'figma', 'requests', 'unlinked_requests', 'availability'], true) && $field === 'status') || (in_array($module, ['wordpress', 'editorial', 'client_contacts'], true) && $field === 'client_id') || (in_array($module, ['wordpress', 'ai_agency', 'figma'], true) && $field === 'project_id')) $q->where($field, $filters[$field]);
                else if (in_array($module, ['requests','unlinked_requests'], true) && in_array($field, ['client_id', 'project_id'])) $q->where('suggested_'.$field, $filters[$field]);
                else if ($field === 'client_id' && $module === 'clients') $q->where('id', $filters[$field]);
                else $q->whereRaw('1 = 0');
            }
            if (isset($filters['updated_since'])) $q->where($module === 'backups' ? DB::raw('COALESCE(finished_at, started_at)') : 'updated_at', '>=', \Carbon\Carbon::parse($filters['updated_since'])->setTimezone('Europe/Rome')->toDateTimeString());
            if ($module === 'availability' || $module === 'holidays') {
                $start = $module === 'availability' ? 'start_date' : 'day';
                $end = $module === 'availability' ? 'end_date' : 'end_day';
                if (isset($filters['to'])) $q->where($start, '<=', $filters['to']);
                if (isset($filters['from'])) $q->whereRaw("COALESCE($end, $start) >= ?", [$filters['from']]);
            }
            if ($task) {
                if (($filters['period'] ?? null) === 'active') {
                    if (isset($filters['to'])) $q->whereRaw('COALESCE(start_date, due_date, DATE(created_at)) <= ?', [$filters['to']]);
                    if (isset($filters['from'])) $q->where(fn ($x) => $x->where('due_date', '>=', $filters['from'])
                        ->orWhere(fn ($open) => $open->whereNull('due_date')->whereNotIn('status', ['done','completed','cancelled'])));
                } elseif (($filters['period'] ?? null) === 'due' || ($filters['strict_period'] ?? false)) {
                    if (isset($filters['to'])) $q->where('due_date', '<=', $filters['to']);
                    if (isset($filters['from'])) $q->where('due_date', '>=', $filters['from']);
                } else {
                    if (isset($filters['to'])) $q->where(fn ($x) => $x->whereNull('due_date')->orWhere('due_date', '<=', $filters['to']));
                    if (isset($filters['from'])) $q->where(fn ($x) => $x->whereNull('due_date')->orWhere('due_date', '>=', $filters['from'])->orWhereNotIn('status', ['done', 'completed', 'cancelled']));
                }
                foreach (['assigned_to_me' => 'task_assignees', 'followed_by_me' => 'task_followers'] as $filter => $table) {
                    if (!isset($filters[$filter])) continue;
                    $ids = DB::table($table)->where('user_id', $user)->select('task_id');
                    if (!app(\App\Services\CommonApiAccess::class)->allows($c, 'users', $user)) $ids->whereRaw('1 = 0');
                    $q->{(bool)$filters[$filter] ? 'whereIn' : 'whereNotIn'}('id', $ids);
                }
            }
            if (!$task && !in_array($module, ['availability','holidays'], true)) {
                $date = $module === 'backups' ? DB::raw('COALESCE(finished_at, started_at)') : 'updated_at';
                if (isset($filters['from'])) $q->whereDate($date, '>=', $filters['from']);
                if (isset($filters['to'])) $q->whereDate($date, '<=', $filters['to']);
            }
            if (!$task && (isset($filters['assigned_to_me']) || isset($filters['followed_by_me']))) $q->whereRaw('1 = 0');
            if ($i === $position[0]) $q->where('id', '>', $position[1]);
            $remaining = $limit - count($data);
            $rows = $q->orderBy('id')->limit($remaining + 1)->get();
            $loaded = $this->preload($c, $module, $rows->take($remaining), $user, $allowed);
            foreach ($rows as $row) {
                if (count($data) === $limit) return response()->json($this->envelope($data, Crypt::encryptString(json_encode(['fingerprint' => $fingerprint, 'position' => $next, 'watermark' => $watermark]))) + ['events_cursor' => $watermark, 'sources' => $sources]);
                $data[] = $this->records->serialize($c, $module, $row, $user, $loaded[$row->id] ?? null);
                $next = [$i, $row->id];
            }
        }
        return response()->json($this->envelope($data) + ['events_cursor' => $watermark, 'sources' => $sources]);
    }

    private function preload($connection, string $module, $rows, string $user, array $allowed): array
    {
        if ($rows->isEmpty() || !in_array($module, ['tasks','ongoing','calendar','subtasks','inventory','projects'], true)) return [];
        return app(\App\Services\MonitoringCaptureBatch::class)->load(
            $connection, $module, $rows, $user, MonitoringAccess::role($user), $allowed
        );
    }

    public function item(Request $r, string $type, string $id)
    {
        [$c, $user] = $this->access->context($r);
        abort_if(in_array($type, MonitoringAccess::LIVE, true), 404);
        abort_unless(in_array($type, $this->access->modules($r, $c), true), 404);
        $row = $this->records->query($c, $type)->where('id', $id)->first();
        abort_unless($row, 404);
        return response()->json($this->envelope([$this->records->detail($c, $type, $row, $user)]));
    }

    public function health(Request $r)
    {
        [$c, $user] = $this->access->context($r);
        [$captureId,$captureFingerprint]=$this->captureSource($c,$user);
        $state = DB::table('monitoring_capture_states')->where('connection_id', $captureId)->where('fingerprint', $captureFingerprint)->first();
        $attempt = DB::table('monitoring_capture_attempts')->where('connection_id', $captureId)->first();
        return response()->json($this->envelope([['live_modules' => array_values(array_intersect(MonitoringAccess::LIVE, MonitoringAccess::allowedModules($c, $user))), 'last_capture_attempt_at' => $attempt?->last_attempt_at, 'capture_error_code' => $attempt?->error_code, 'connection_expires_at' => $c->expires_at?->toIso8601String(), 'sources' => app(\App\Services\MonitoringHealth::class)->sources($this->access->modules($r, $c), $user), 'event_feed' => $state ? 'initialized' : 'not_configured', 'last_capture_at' => $state?->last_success_at, 'capture_status' => $attempt?->error_code ? 'error' : (!$state ? 'not_configured' : (\Carbon\Carbon::parse($state->last_success_at)->lt(now()->subMinutes(max(5, 2 * config('monitoring.capture.interval_minutes', 5)))) ? 'stale' : 'ok')), 'unavailable_sources' => ['accounting' => 'not_configured', 'hosting_domain_ssl' => 'unknown', 'repository_jobs' => 'unknown'], 'email_feed' => 'not_configured']]));
    }

    public function events(Request $r)
    {
        [$c, $user] = $this->access->context($r);
        $r->validate(['cursor' => 'sometimes|string|max:4096', 'limit' => 'sometimes|integer|min:1|max:100']);
        $modules = $this->access->modules($r, $c, $allowed);
        [$captureId,$fingerprint,$bindingFingerprint]=$this->captureSource($c,$user);
        $state = DB::table('monitoring_capture_states')->where('connection_id', $captureId)->first();
        abort_unless($state && $state->fingerprint === $fingerprint, $r->filled('cursor') ? 410 : 503, 'Registro eventi non inizializzato.');
        abort_if(array_intersect($modules, MonitoringAccess::LIVE), 422);
        $binding = hash('sha256', json_encode([$bindingFingerprint, $modules, $state->generation]));
        $after = 0;
        if ($r->filled('cursor')) {
            try { $payload = json_decode(Crypt::decryptString($r->query('cursor')), true); } catch (\Throwable) { abort(410); }
            abort_unless(($payload['binding'] ?? null) === $binding, 410);
            $after = (int) $payload['after'];
        }
        $limit = (int) $r->input('limit', 100);
        $query = DB::table('monitoring_events')->where('connection_id', $captureId)->whereIn('module', $modules)->where('id', '>', $after);
        $ai = $c instanceof \App\Models\AiMonitoringContext;
        $watermark = null;
        if ($ai) {
            // Apply the grant inside the event query, before counting/pagination.
            // A hidden event never changes has_more or the visible result size.
            $watermark = (int) ((clone $query)->max('id') ?? $after);
            if ($watermark === $after) {
                $cursor = Crypt::encryptString(json_encode(['binding'=>$binding, 'after'=>$after]));
                $response = $this->envelope([], $cursor);
                $response['has_more'] = false;
                return response()->json($response);
            }
            $query->where('id', '<=', $watermark)->where(function ($visible) use ($c, $modules) {
                $visible->whereRaw('1 = 0');
                foreach ($modules as $module) {
                    $visible->orWhere(fn ($q) => $q->where('module', $module)->whereIn('entity_id', $this->records->query($c, $module)->select('id')));
                }
            });
        }
        $rows = $query->orderBy('id')->limit($limit + 1)->get();
        $data = [];
        $page = $rows->take($limit);
        $records = $loaded = [];
        foreach ($page->groupBy('module') as $module => $events) {
            $records[$module] = $this->records->query($c, $module)
                ->whereIn('id', $events->pluck('entity_id')->unique()->values()->all())->get()->keyBy('id');
            $loaded[$module] = $this->preload($c, $module, $records[$module], $user, $allowed);
        }
        foreach ($page as $event) {
            $after = $event->id;
            $record = $records[$event->module]->get($event->entity_id);
            if (!$record && ($c instanceof \App\Models\AiMonitoringContext || $event->event_type !== 'removed_from_view')) continue;
            $item = $record ? $this->records->serialize($c, $event->module, $record, $user, $loaded[$event->module][$record->id] ?? null) : ['entity_id' => $event->entity_id, 'entity_type' => $event->module];
            $data[] = [...$item, 'event_id' => $ai ? hash_hmac('sha256', $c->id.':'.$event->id, config('app.key')) : (string) $event->id, 'event_type' => $event->module.'.'.$event->event_type, 'changed_at' => \Carbon\Carbon::parse($event->changed_at, 'Europe/Rome')->toIso8601String(), 'changed_fields' => $record && !($c instanceof \App\Models\AiMonitoringContext) ? json_decode($event->changed_fields, true) : []];
        }
        if ($ai && $rows->count() <= $limit) $after = $watermark;
        $response = $this->envelope($data, Crypt::encryptString(json_encode(['binding' => $binding, 'after' => $after])));
        $response['has_more'] = $rows->count() > $limit;
        return response()->json($response);
    }
}
