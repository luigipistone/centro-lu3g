<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MonitoringHealth
{
    public function sources(array $modules, string $user): array
    {
        $sources = array_map(fn ($m) => ['module' => $m, 'status' => 'unknown', 'data_as_of' => null, 'last_success_at' => null, 'last_attempt_at' => null, 'error_code' => null], $modules);
        if (in_array('drive', $modules, true)) {
            $index = array_search('drive', array_column($sources, 'module'), true);
            $sources[$index]['content_access'] = 'metadata_only';
            if (app(GoogleDriveStorage::class)->root() === '') {
                $sources[$index]['status'] = 'not_configured';
            }
        }
        if (in_array('calendar', $modules, true)) {
            foreach (['google_calendar' => 'google_calendar_settings', 'teamleader' => 'teamleader_settings'] as $name => $table) {
                $sources[] = $this->sync($name, DB::table($table));
            }
        }
        if (array_intersect(['requests','unlinked_requests'], $modules)) {
            $sources[] = $this->sync('gmail_requests', DB::table('gmail_connections')->where('user_id', $user));
        }
        foreach (['backups' => 'backup_runs', 'report_sync' => 'report_sync_runs'] as $module => $table) {
            if (!in_array($module, $modules, true)) continue;
            $last = DB::table($table)->orderByDesc('started_at')->first(['status', 'started_at', 'finished_at']);
            $success = DB::table($table)->whereIn('status', ['success', 'completed', 'complete'])->whereNotNull('finished_at')->max('finished_at');
            $sources[] = ['module' => $module.'_history', 'status' => !$last ? 'unknown' : (in_array($last->status, ['failed', 'error'], true) ? 'error' : ($success ? 'ok' : 'unknown')), 'data_as_of' => $success ? Carbon::parse($success, 'Europe/Rome')->toIso8601String() : null, 'last_success_at' => $success ? Carbon::parse($success, 'Europe/Rome')->toIso8601String() : null, 'last_attempt_at' => $last?->started_at ? Carbon::parse($last->started_at, 'Europe/Rome')->toIso8601String() : null, 'error_code' => $last && in_array($last->status, ['failed', 'error'], true) ? 'job_failed' : null];
        }
        return $sources;
    }

    private function sync(string $name, $query): array
    {
        $row = $query->select('enabled', 'last_synced_at', 'requested_at')->selectRaw("CASE WHEN last_error IS NULL OR last_error = '' THEN 0 ELSE 1 END AS has_error")->first();
        $success = $row?->last_synced_at ? Carbon::parse($row->last_synced_at, 'Europe/Rome') : null;
        $status = match (true) {
            !$row || !$row->enabled => 'not_configured',
            (bool) $row->has_error => 'error',
            !$success => 'unknown',
            $success->lt(now()->subDay()) => 'stale',
            default => 'ok',
        };
        return ['module' => $name, 'status' => $status, 'data_as_of' => $success?->toIso8601String(), 'last_success_at' => $success?->toIso8601String(), 'last_attempt_at' => null, 'requested_at' => $row?->requested_at ? Carbon::parse($row->requested_at, 'Europe/Rome')->toIso8601String() : null, 'error_code' => $status === 'error' ? 'sync_failed' : null];
    }
}
