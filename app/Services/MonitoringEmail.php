<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class MonitoringEmail
{
    public function __construct(private MonitoringRecords $records) {}

    public function preview(ApiConnection $c, string $kind): array
    {
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->where('account_status', 'active')->value('id');
        abort_unless($user && MonitoringAccess::role($user) && app(CommonApiAccess::class)->ownerEnabled($c)
            && $c->kind === 'general' && in_array('monitoring:read', $c->scopes, true) && !array_diff($c->scopes, MonitoringAccess::SCOPES), 403);
        abort_unless(in_array($kind, ['snapshot', 'events', 'health'], true), 422);
        $modules = MonitoringAccess::allowedModules($c, $user);
        $fingerprint = MonitoringCapture::fingerprint($c, $user);
        $state = DB::table('monitoring_capture_states')->where('connection_id', $c->id)->where('fingerprint', $fingerprint)->first();
        $delivery = DB::table('monitoring_email_deliveries')->where('connection_id', $c->id)->where('kind', $kind)->where('fingerprint', $fingerprint)->first();
        $data = [];
        $after = (int) ($delivery?->last_event_id ?? 0);
        $hasMore = false;
        if ($kind === 'events') {
            if ($state) {
                $rows = DB::table('monitoring_events')->where('connection_id', $c->id)->whereIn('module', $modules)->where('id', '>', $after)->orderBy('id')->limit(101)->get();
                $hasMore = $rows->count() > 100;
                foreach ($rows->take(100) as $event) {
                    $after = $event->id;
                    $row = $this->records->query($c, $event->module)->where('id', $event->entity_id)->first();
                    if (!$row && $event->event_type !== 'removed_from_view') continue;
                    $data[] = [...($row ? $this->records->serialize($c, $event->module, $row, $user) : ['entity_id' => $event->entity_id, 'entity_type' => $event->module]), 'event_id' => (string) $event->id, 'event_type' => $event->module.'.'.$event->event_type, 'changed_at' => \Carbon\Carbon::parse($event->changed_at, 'Europe/Rome')->toIso8601String(), 'changed_fields' => $row ? json_decode($event->changed_fields, true) : []];
                }
            }
        } elseif ($kind === 'snapshot') {
            foreach ($modules as $module) {
                $query = $this->records->query($c, $module);
                if ($module === 'tasks') $query->where('status', '!=', 'done')->where(fn ($q) => $q->whereNull('due_date')->orWhere('due_date', '<=', now('Europe/Rome')->addDays(7)->toDateString()));
                $rows = $query->orderBy('id')->limit(101)->get();
                foreach ($rows as $row) {
                    if (count($data) >= 100) { $hasMore = true; break 2; }
                    $data[] = $this->records->serialize($c, $module, $row, $user);
                }
            }
        } else {
            $data = app(MonitoringHealth::class)->sources($modules, $user);
            $attempt = DB::table('monitoring_capture_attempts')->where('connection_id', $c->id)->first();
            if ($attempt?->error_code) $data[] = ['module' => 'capture', 'status' => 'error', 'error_code' => $attempt->error_code];
        }
        return ['fingerprint' => $fingerprint, 'last_event_id' => $after, 'data' => ['schema_version' => '1.0', 'generated_at' => now()->utc()->toIso8601String(), 'timezone' => 'Europe/Rome', 'next_cursor' => null, 'has_more' => $hasMore, 'data' => $data]];
    }

    public function deliver(ApiConnection $c, string $kind): void
    {
        if (!config('monitoring.email.enabled') || !DB::table('monitoring_email_settings')->where('connection_id', $c->id)->where('enabled', true)->exists()) return;
        $from = config('monitoring.email.from');
        $smtp = config('monitoring.email.smtp');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !str_ends_with(strtolower($from), '@lu3g.it') || !$smtp['host'] || !$smtp['username'] || !$smtp['password']) return;
        $report = $this->preview($c, $kind);
        $data = $report['data']['data'];
        $fingerprint = $report['fingerprint'];
        $key = match ($kind) {
            'snapshot' => now('Europe/Rome')->toDateString(),
            'events' => (string) $report['last_event_id'],
            'health' => hash('sha256', json_encode(array_values(array_map(fn ($row) => [$row['module'], $row['status'], $row['error_code'] ?? null], $data)))),
        };
        $state = DB::table('monitoring_email_deliveries')->where('connection_id', $c->id)->where('kind', $kind);
        $previous = $state->first();
        if ($kind === 'events' && !$data) {
            if ($report['last_event_id'] > 0) DB::table('monitoring_email_deliveries')->updateOrInsert(['connection_id' => $c->id, 'kind' => $kind], ['fingerprint' => $fingerprint, 'last_event_id' => $report['last_event_id']]);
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
        // Recheck authorization immediately before delivery; no implicit reuse of existing SMTP.
        $current = ApiConnection::findOrFail($c->id);
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->value('id');
        if (!$user || !app(CommonApiAccess::class)->ownerEnabled($current) || MonitoringCapture::fingerprint($current, $user) !== $fingerprint || !DB::table('monitoring_email_settings')->where('connection_id', $c->id)->where('enabled', true)->exists()) return;
        $identity = ['connection_id' => $c->id, 'kind' => $kind];
        DB::table('monitoring_email_deliveries')->updateOrInsert($identity, ['fingerprint' => $fingerprint, 'last_attempt_at' => now(), 'error_code' => null]);
        try {
            Mail::build($smtp)->raw('Report autorizzato Centro Monitoring.', function ($message) use ($from, $kind, $report) {
                $message->from($from)->to(MonitoringAccess::EMAIL)->subject('[CENTRO MONITORING] '.$kind.' '.now('Europe/Rome')->toDateString())->attachData(json_encode($report['data'], JSON_THROW_ON_ERROR), 'centro-monitoring.json', ['mime' => 'application/json']);
            });
            DB::table('monitoring_email_deliveries')->where($identity)->update(['dedupe_key' => $key, 'last_event_id' => $report['last_event_id'], 'last_success_at' => now()]);
        } catch (\Throwable) {
            DB::table('monitoring_email_deliveries')->where($identity)->update(['error_code' => 'delivery_failed']);
        }
    }
}
