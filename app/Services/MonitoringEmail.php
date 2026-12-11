<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class MonitoringEmail
{
    private const PAGE_SIZE = 100;

    public function __construct(private MonitoringRecords $records, private MonitoringCaptureBatch $batch) {}

    public function preview(ApiConnection $c, string $kind): array
    {
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->where('account_status', 'active')->value('id');
        abort_unless($user && MonitoringAccess::role($user) && app(CommonApiAccess::class)->ownerEnabled($c)
            && $c->kind === 'general' && in_array('monitoring:read', $c->scopes, true) && !array_diff($c->scopes, MonitoringAccess::SCOPES), 403);
        abort_unless(in_array($kind, ['snapshot', 'events', 'health'], true), 422);

        return DB::transaction(function () use ($c, $kind, $user) {
            $modules = MonitoringAccess::allowedModules($c, $user);
            $ordered = array_values(array_intersect(['tasks', 'projects', 'calendar', 'requests', 'availability', 'notifications', 'comments', 'wordpress', 'ai_agency', 'testing_sites', 'smtp', 'smtp_tests', 'video', 'report_sync', 'backups', 'figma', 'editorial', 'licenses', 'inventory', 'airmail', 'documents', 'holidays', 'services', 'clients', 'password_summary'], $modules));
            $ordered = array_values(array_unique(array_merge($ordered, $modules)));
            $fingerprint = MonitoringCapture::fingerprint($c, $user);
            $state = DB::table('monitoring_capture_states')->where('connection_id', $c->id)->where('fingerprint', $fingerprint)->first();
            $delivery = DB::table('monitoring_email_deliveries')->where('connection_id', $c->id)->where('kind', $kind)->where('fingerprint', $fingerprint)->first();
            $after = (int) ($delivery?->last_event_id ?? 0);
            $startCursor = $after;
            $watermark = null;
            $pages = [];
            $data = [];
            $counts = array_fill_keys($ordered, 0);
            $suppressed = 0;
            $redacted = 0;
            $complete = true;
            $generated = now()->utc()->toIso8601String();
            $reportId = (string) Str::uuid();
            $add = function (string $module, array $rows) use (&$pages, &$data, &$counts, &$redacted) {
                if (!$rows) return;
                foreach ($rows as &$row) {
                    // Free-text labels can accidentally contain credentials. Omit
                    // obvious credential assignments while retaining operational IDs.
                    $sensitive = fn ($value) => is_string($value) && preg_match('~(?:password|passwd|secret|api[_ -]?key|access[_ -]?token|token|credenziali)\s*[:=]\s*\S+|https?://[^/\s]+:[^/\s]+@~i', $value);
                    $masked = false;
                    if ($sensitive($row['title'] ?? null)) {
                        $row['title'] = '[testo riservato omesso]';
                        $masked = true;
                    }
                    foreach (['title', 'name', 'subject'] as $field) {
                        if ($sensitive($row['details'][$field] ?? null)) {
                            $row['details'][$field] = '[testo riservato omesso]';
                            $masked = true;
                        }
                    }
                    if ($masked) $redacted++;
                }
                unset($row);
                $counts[$module] = ($counts[$module] ?? 0) + count($rows);
                $pages[] = ['module' => $module, 'rows' => $rows];
                array_push($data, ...$rows);
            };
            $sources = app(MonitoringHealth::class)->sources($modules, $user);
            if ($kind === 'events') {
                if ($state) {
                    // Fixed upper bound: events arriving during report generation remain
                    // for the next run. Traverse every page, even if all rows are hidden.
                    $query = DB::table('monitoring_events')->where('connection_id', $c->id)->whereIn('module', $modules)->where('id', '>', $after);
                    $watermark = (int) ((clone $query)->max('id') ?? $after);
                    $query->where('id', '<=', $watermark)->chunkById(self::PAGE_SIZE, function ($events) use ($c, $user, &$after, &$suppressed, $add) {
                        $rows = [];
                        foreach ($events as $event) {
                            $after = (int) $event->id;
                            $row = $this->records->query($c, $event->module)->where('id', $event->entity_id)->first();
                            if (!$row && $event->event_type !== 'removed_from_view') {
                                $suppressed++;
                                continue;
                            }
                            $rows[] = [...($row ? $this->records->serialize($c, $event->module, $row, $user) : ['entity_id' => $event->entity_id, 'entity_type' => $event->module]), 'event_id' => (string) $event->id, 'event_type' => $event->module.'.'.$event->event_type, 'changed_at' => \Carbon\Carbon::parse($event->changed_at, 'Europe/Rome')->toIso8601String(), 'changed_fields' => $row ? json_decode($event->changed_fields, true) : []];
                        }
                        $add('events', $rows);
                    }, 'id');
                    $counts = array_fill_keys($ordered, 0);
                    foreach ($data as $row) $counts[$row['entity_type']]++;
                } else {
                    $complete = false;
                }
            } elseif ($kind === 'snapshot') {
                $role = MonitoringAccess::role($user);
                $dueCutoff = now('Europe/Rome')->addDays(7)->toDateString();
                foreach ($ordered as $module) {
                    $query = $this->records->query($c, $module);
                    // All authorized projected rows, with open work before completed
                    // work. No title, body, attachment or credential expansion.
                    $queries = $module === 'tasks' ? [
                        (clone $query)->where('status', '!=', 'done')->whereNotNull('due_date')->where('due_date', '<=', $dueCutoff),
                        (clone $query)->where('status', '!=', 'done')->where(fn ($q) => $q->whereNull('due_date')->orWhere('due_date', '>', $dueCutoff)),
                        (clone $query)->where(fn ($q) => $q->where('status', 'done')->orWhereNull('status')),
                    ] : [$query];
                    foreach ($queries as $pageQuery) {
                        $pageQuery->chunkById(self::PAGE_SIZE, function ($rows) use ($c, $module, $user, $role, $modules, $add) {
                            $loaded = $this->batch->load($c, $module, $rows, $user, $role, $modules);
                            $add($module, $rows->map(fn ($row) => $this->records->serialize($c, $module, $row, $user, $loaded[$row->id]))->all());
                        }, 'id');
                    }
                }
            } else {
                $health = $sources;
                $attempt = DB::table('monitoring_capture_attempts')->where('connection_id', $c->id)->first();
                if ($attempt?->error_code) $health[] = ['module' => 'capture', 'status' => 'error', 'error_code' => $attempt->error_code];
                foreach (array_chunk($health, self::PAGE_SIZE) as $rows) $add('health', $rows);
                $counts = [];
                foreach ($health as $row) $counts[$row['module']] = ($counts[$row['module']] ?? 0) + 1;
            }
            $parts = [];
            $partIndex = [];
            $total = count($pages);
            foreach ($pages as $i => $page) {
                $module = $page['module'];
                $sequence = ($partIndex[$module] ?? 0) + 1;
                $partIndex[$module] = $sequence;
                $name = sprintf('centro-monitoring-%s-%03d.json', $module, $sequence);
                $parts[$name] = ['schema_version' => '1.0', 'report_id' => $reportId, 'generated_at' => $generated, 'timezone' => 'Europe/Rome', 'kind' => $kind, 'module' => $module, 'part' => $i + 1, 'parts' => $total, 'module_part' => $sequence, 'has_more' => $i + 1 < $total, 'data' => $page['rows']];
            }
            $manifest = [
                'schema_version' => '1.1', 'report_id' => $reportId, 'kind' => $kind, 'generated_at' => $generated, 'timezone' => 'Europe/Rome',
                'complete' => $complete, 'has_more' => !$complete, 'page_size' => self::PAGE_SIZE,
                'total_records' => count($data), 'total_parts' => $total, 'module_counts' => $counts,
                'parts' => array_map(fn ($name, $part) => ['filename' => $name, 'module' => $part['module'], 'part' => $part['part'], 'record_count' => count($part['data'])], array_keys($parts), array_values($parts)),
                'sources' => $sources, 'unavailable_sources' => array_merge(['accounting' => 'not_configured', 'hosting_domain_ssl' => 'unknown', 'repository_jobs' => 'unknown'], array_column(array_filter($sources, fn ($source) => in_array($source['status'], ['not_configured', 'error', 'stale'], true)), 'status', 'module')),
                'truncated' => false, 'limitations' => $complete ? [] : ['event_capture_not_initialized'],
                'suppressed_out_of_scope_events' => $suppressed, 'redacted_records' => $redacted,
                'event_cursor_from' => $kind === 'events' ? $startCursor : null, 'event_cursor_to' => $kind === 'events' ? $after : null, 'event_watermark' => $watermark,
            ];
            return ['fingerprint' => $fingerprint, 'last_event_id' => $after, 'manifest' => $manifest, 'parts' => $parts,
                // The preview remains a flattened envelope for the admin UI and review hash.
                'data' => ['schema_version' => '1.0', 'report_id' => $reportId, 'generated_at' => $generated, 'timezone' => 'Europe/Rome', 'next_cursor' => null, 'has_more' => !$complete, 'manifest' => $manifest, 'data' => $data]];
        });
    }

    public function attachReport($message, array $report): void
    {
        $message->attachData(json_encode($report['manifest'], JSON_THROW_ON_ERROR), 'centro-monitoring.json', ['mime' => 'application/json']);
        foreach ($report['parts'] as $name => $part) {
            $message->attachData(json_encode($part, JSON_THROW_ON_ERROR), $name, ['mime' => 'application/json']);
        }
    }

    public function deliver(ApiConnection $c, string $kind): void
    {
        if (!config('monitoring.email.enabled') || !DB::table('monitoring_email_settings')->where('connection_id', $c->id)->where('enabled', true)->exists()) return;
        $transport = app(MonitoringSmtpTransport::class)->resolve();
        if (!$transport) return;
        $from = $transport['from'];
        $smtp = $transport['smtp'];
        $report = $this->preview($c, $kind);
        if (!$report['manifest']['complete']) return;
        $data = $report['data']['data'];
        $fingerprint = $report['fingerprint'];
        $key = match ($kind) {
            // New format supersedes today's previously truncated snapshot once.
            'snapshot' => 'v2:'.now('Europe/Rome')->toDateString(),
            'events' => (string) $report['last_event_id'],
            'health' => hash('sha256', json_encode(array_values(array_map(fn ($row) => [$row['module'], $row['status'], $row['error_code'] ?? null], $data)))),
        };
        $identity = ['connection_id' => $c->id, 'kind' => $kind];
        $state = DB::table('monitoring_email_deliveries')->where($identity);
        $previous = $state->first();
        // Recheck authorization before any cursor change, including a wholly hidden page.
        $current = ApiConnection::findOrFail($c->id);
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->value('id');
        if (!$user || !$current->enabled() || !app(CommonApiAccess::class)->ownerEnabled($current) || MonitoringCapture::fingerprint($current, $user) !== $fingerprint || !DB::table('monitoring_email_settings')->where('connection_id', $c->id)->where('enabled', true)->exists()) return;
        if ($kind === 'events' && !$data) {
            if ($report['last_event_id'] > $report['manifest']['event_cursor_from']) DB::table('monitoring_email_deliveries')->updateOrInsert($identity, ['fingerprint' => $fingerprint, 'last_event_id' => $report['last_event_id'], 'dedupe_key' => (string) $report['last_event_id'], 'error_code' => null]);
            return;
        }
        if ($kind === 'health' && !collect($data)->contains(fn ($row) => in_array($row['status'], ['error', 'stale'], true))) {
            if ($previous) $state->update(['dedupe_key' => null]);
            return;
        }
        if ($previous?->last_attempt_at && $previous->error_code && \Carbon\Carbon::parse($previous->last_attempt_at)->gt(now()->subMinutes(30))) return;
        if ($previous && $previous->fingerprint !== $fingerprint) {
            $state->update(['dedupe_key' => null, 'last_event_id' => 0, 'error_code' => null]);
            $previous = null;
        }
        if ($previous?->fingerprint === $fingerprint && $previous?->dedupe_key === $key) return;
        DB::table('monitoring_email_deliveries')->updateOrInsert($identity, ['fingerprint' => $fingerprint, 'last_attempt_at' => now(), 'error_code' => null]);
        try {
            $sent = Mail::build($smtp)->raw('Report autorizzato Centro Monitoring. Il manifest centro-monitoring.json elenca tutte le parti del report.', function ($message) use ($from, $kind, $report) {
                $message->from($from)->to(MonitoringAccess::EMAIL)->subject('[CENTRO MONITORING] '.$kind.' '.now('Europe/Rome')->toDateString());
                $this->attachReport($message, $report);
            });
            if (!$sent) throw new \RuntimeException('Message not accepted.');
            // The cursor advances only after the entire email has been accepted.
            DB::table('monitoring_email_deliveries')->where($identity)->update(['dedupe_key' => $key, 'last_event_id' => $report['last_event_id'], 'last_success_at' => now()]);
        } catch (\Throwable) {
            DB::table('monitoring_email_deliveries')->where($identity)->update(['error_code' => 'delivery_failed']);
        }
    }
}
