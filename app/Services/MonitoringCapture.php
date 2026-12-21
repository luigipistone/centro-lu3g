<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Support\Facades\DB;

class MonitoringCapture
{
    public function __construct(private MonitoringRecords $records, private MonitoringCaptureBatch $batch) {}

    public static function fingerprint(ApiConnection $c, string $user): string
    {
        if ($c instanceof \App\Models\AiMonitoringContext) return hash('sha256', json_encode([$c->id,$c->scopes,$c->access_policy,app(AiMonitoringAccess::class)->permissionFingerprint($user)]));
        return hash('sha256', json_encode([$c->id, $c->access_policy, $c->scopes, $user, MonitoringAccess::role($user), MonitoringAccess::allowedModules($c, $user)]));
    }

    // Only run through the dedicated command. No capture, mail or business mutation on GET.
    public function run(ApiConnection $c, string $user): void
    {
        $started = microtime(true);
        DB::transaction(function () use ($c, $user, $started) {
            $ai = $c instanceof \App\Models\AiMonitoringContext;
            $c = $ai ? app(AiMonitoringAccess::class)->shared($user) : ApiConnection::whereKey($c->id)->firstOrFail();
            if (!$c || (!$ai && !app(CommonApiAccess::class)->ownerEnabled($c)) || !in_array('monitoring:read', $c->scopes, true) || array_diff($c->scopes, MonitoringAccess::SCOPES)) return;
            $fingerprint = self::fingerprint($c, $user);
            $state = DB::table('monitoring_capture_states')->where('connection_id', $c->id)->first();
            $initial = !$state || $state->fingerprint !== $fingerprint;
            if ($initial) {
                foreach (['monitoring_events', 'monitoring_records'] as $table) DB::table($table)->where('connection_id', $c->id)->delete();
            }
            $modules = array_values(array_diff(MonitoringAccess::allowedModules($c, $user), MonitoringAccess::LIVE));
            $role = MonitoringAccess::role($user);
            $key = config('app.key');
            $memo = [];
            foreach ($modules as $module) {
                $old = DB::table('monitoring_records')->where('connection_id', $c->id)->where('module', $module);
                $remaining = $initial ? [] : array_fill_keys((clone $old)->orderBy('entity_id')->pluck('entity_id')->all(), true);
                $source = $this->records->query($c, $module);
                // Keep the authorized query free of page boundaries for cross-page dependencies.
                (clone $source)->chunkById(200, function ($rows) use ($c, $module, $user, $role, $modules, $old, &$remaining, $initial, $started, $source, $key, &$memo) {
                    if (microtime(true) - $started > 45) throw new \RuntimeException('capture_budget_exceeded');
                    $loaded = $this->batch->load($c, $module, $rows, $user, $role, $modules, $source);
                    $previousRows = !$remaining ? [] : (clone $old)->whereIn('entity_id', $rows->pluck('id')->all())->pluck('payload', 'entity_id');
                    $records = [];
                    $events = [];
                    foreach ($rows as $row) {
                        if (microtime(true) - $started > 45) throw new \RuntimeException('capture_budget_exceeded');
                        unset($remaining[$row->id]);
                        $values = $this->records->serialize($c, $module, $row, $user, $loaded[$row->id]);
                        $data = [];
                        foreach ($values as $field => $value) {
                            $json = json_encode($value, JSON_THROW_ON_ERROR);
                            // Bound reuse of common values to this capture and key.
                            $hash = $memo[$json] ?? hash_hmac('sha256', $json, $key);
                            if (strlen($json) <= 64 && count($memo) < 256) $memo[$json] = $hash;
                            $data[$field] = $hash;
                        }
                        $payload = json_encode($data, JSON_THROW_ON_ERROR);
                        // Fall back to field comparison if the database reformats JSON.
                        if (($previousRows[$row->id] ?? null) === $payload) continue;
                        $previous = isset($previousRows[$row->id]) ? json_decode($previousRows[$row->id], true) : null;
                        $changes = $previous ? array_keys(array_filter($data, fn ($v, $k) => $v !== ($previous[$k] ?? null), ARRAY_FILTER_USE_BOTH)) : [];
                        if (!$initial && (!$previous || $changes)) $events[] = $this->event($c, $module, $row->id, $previous ? 'updated' : 'created', $changes);
                        if (!$previous || $changes) $records[] = ['connection_id' => $c->id, 'module' => $module, 'entity_id' => $row->id, 'payload' => $payload];
                    }
                    if ($events) DB::table('monitoring_events')->insert($events);
                    if ($records) DB::table('monitoring_records')->upsert($records, ['connection_id', 'module', 'entity_id'], ['payload']);
                }, 'id');
                foreach (array_chunk(array_keys($remaining), 200) as $removed) {
                    if (microtime(true) - $started > 45) throw new \RuntimeException('capture_budget_exceeded');
                    DB::table('monitoring_events')->insert(array_map(fn ($id) => $this->event($c, $module, $id, 'removed_from_view', []), $removed));
                    (clone $old)->whereIn('entity_id', $removed)->delete();
                }
            }
            $current = $ai ? app(AiMonitoringAccess::class)->shared($user) : ApiConnection::findOrFail($c->id);
            if (!$current || (!$ai && !app(CommonApiAccess::class)->ownerEnabled($current)) || self::fingerprint($current, $user) !== $fingerprint) throw new \RuntimeException('authorization_changed');
            DB::table('monitoring_capture_states')->updateOrInsert(['connection_id' => $c->id], ['fingerprint' => $fingerprint, 'last_success_at' => now(), 'generation' => $initial ? (string) \Illuminate\Support\Str::uuid() : $state->generation]);
        });
    }

    private function event(ApiConnection $c, string $module, string $id, string $type, array $changes): array
    {
        return ['connection_id' => $c->id, 'module' => $module, 'entity_id' => $id, 'event_type' => $type, 'changed_fields' => json_encode($changes), 'changed_at' => now()];
    }
}
