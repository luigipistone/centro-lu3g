<?php

namespace Tests\Performance;

use App\Models\ApiConnection;
use App\Models\User;
use App\Services\MonitoringAccess;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringCaptureBenchmarkTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as refreshSyntheticDatabase; }

    public function refreshDatabase(): void
    {
        // Validate before RefreshDatabase can run any migrations.
        $driver = config('database.default');
        $db = config('database.connections.'.$driver);
        if (app()->environment() !== 'testing' || !(
            ($driver === 'sqlite' && $db['database'] === ':memory:') ||
            ($driver === 'mysql' && getenv('MONITORING_BENCHMARK_MYSQL') === '1' && $db['host'] === '127.0.0.1'
                && $db['database'] === 'centro_monitoring_benchmark' && $db['username'] === 'monitor_bench' && empty($db['url']))
        )) throw new \RuntimeException('Benchmark requires isolated synthetic test database.');
        $this->refreshSyntheticDatabase();
    }

    protected function migrateFreshUsing(): array
    {
        if (config('database.default') !== 'mysql') return ['--seed' => false];
        // Fresh MySQL has unrelated legacy migration failures. Use original
        // migrations relevant to this synthetic clients/projects/tasks workload
        // (including the existing task indexes), not a modified production schema.
        $paths = array_map(fn ($file) => database_path('migrations/'.$file), [
            '0001_01_01_000000_create_users_table.php',
            '0001_01_01_000001_create_cache_table.php',
            '0001_01_01_000002_create_jobs_table.php',
            '2026_06_10_000100_create_centro_domain_tables.php',
            '2026_06_17_000300_add_archived_at_to_notifications_table.php',
            '2026_06_17_000500_add_position_to_tasks_table.php',
            '2026_06_19_001100_create_task_dependencies_table.php',
            '2026_06_22_000300_create_project_sections_table.php',
            '2026_07_17_000100_add_high_usage_indexes.php',
            '2026_07_23_000200_add_service_and_figma_to_projects_table.php',
            '2026_07_23_000300_create_figma_integration.php',
            '2026_07_23_000400_add_figma_expiry_and_sync_metadata.php',
            '2026_09_22_000100_add_role_permissions_user_states_and_audit_logs.php',
            '2026_10_02_000100_create_section_availability_table.php',
            '2026_10_20_000001_add_active_to_clients_table.php',
            '2026_11_05_180000_create_report_sync_structure.php',
            '2026_11_06_120000_remove_unused_client_fields.php',
            '2026_11_06_150000_add_client_hierarchy.php',
            '2026_11_09_150000_create_integration_api_tables.php',
            '2026_11_09_170000_expand_common_api.php',
            '2026_11_09_190000_make_api_connection_site_optional.php',
            '2026_11_09_200000_fix_api_connection_expiration_column.php',
            '2026_11_10_100000_create_google_calendar_integration.php',
            '2026_11_12_120000_create_teamleader_settings.php',
            '2026_11_12_140000_add_teamleader_sync.php',
            '2026_12_11_000100_create_monitoring_tables.php',
            '2026_12_11_000200_create_monitoring_email_tables.php',
            '2026_12_11_000300_create_ai_monitoring_tables.php',
        ]);
        return ['--path' => $paths, '--realpath' => true, '--seed' => false];
    }

    public function test_benchmark_representative_task_workload(): void
    {
        // Intentionally outside the standard Unit/Feature suites. Synthetic only.
        $this->assertSame('testing', app()->environment());
        $this->assertContains(DB::connection()->getDatabaseName(), [':memory:', 'centro_monitoring_benchmark']);
        $this->assertFalse(config('monitoring.capture.enabled'));
        $this->assertNull(config('monitoring.email'));
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $people = [$user->id];
        for ($i = 0; $i < 9; $i++) $people[] = User::factory()->create()->id;
        $clients = $projects = $tasks = [];
        for ($i = 0; $i < 20; $i++) {
            $id = (string) Str::uuid();
            DB::table('clients')->insert(['id' => $id, 'name' => 'Synthetic client '.$i]);
            $clients[] = $id;
            for ($j = 0; $j < 2; $j++) {
                $pid = (string) Str::uuid();
                DB::table('projects')->insert(['id' => $pid, 'client_id' => $id, 'name' => 'Synthetic project '.$i.'-'.$j]);
                $projects[] = [$pid, $id];
            }
        }
        $connection = ApiConnection::create(['name' => 'Synthetic benchmark', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read', 'monitoring:projects:read', 'monitoring:tasks:read'], 'access_policy' => ['clients' => ['all' => true], 'projects' => ['all' => true], 'users' => ['all' => true]]]);
        $metrics = null;
        DB::listen(function (QueryExecuted $query) use (&$metrics) {
            if ($metrics === null) return;
            $metrics['queries']++;
            $metrics['sql_ms'] += $query->time;
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $metrics['writes']++;
                if (!preg_match('/\bmonitoring_[a-z_]+\b/i', $query->sql)) $metrics['non_monitoring_writes']++;
            }
        });
        $measure = function (string $phase, int $size) use (&$metrics) {
            $metrics = ['driver' => DB::connection()->getDriverName(), 'phase' => $phase, 'tasks' => $size, 'queries' => 0, 'writes' => 0, 'non_monitoring_writes' => 0, 'sql_ms' => 0.0];
            if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
            $start = hrtime(true);
            $cpu = getrusage();
            $this->artisan('monitoring:capture')->assertSuccessful();
            $elapsed = (hrtime(true) - $start) / 1e6;
            $after = getrusage();
            $cpuMs = fn ($r) => 1000 * ($r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec']) + ($r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec']) / 1000;
            $result = $metrics + ['wall_ms' => round($elapsed, 2), 'cpu_ms' => round($cpuMs($after) - $cpuMs($cpu), 2), 'peak_php_mib' => round(memory_get_peak_usage(true) / 1048576, 2)];
            $result['sql_ms'] = round($result['sql_ms'], 2);
            $metrics = null;
            $this->assertSame(0, $result['non_monitoring_writes']);
            fwrite(STDERR, "MONITORING_BENCH ".json_encode($result)."\n");
        };
        foreach ([250, 1000, 5000] as $size) {
            for ($i = count($tasks); $i < $size; $i++) {
                [$project, $client] = $projects[$i % count($projects)];
                $id = (string) Str::uuid();
                DB::table('tasks')->insert(['id' => $id, 'client_id' => $client, 'project_id' => $project, 'title' => 'Synthetic task '.$i, 'status' => $i % 4 === 0 ? 'done' : 'todo', 'due_date' => now()->addDays($i % 14 - 7)->toDateString()]);
                DB::table('task_assignees')->insert(['id' => (string) Str::uuid(), 'task_id' => $id, 'user_id' => $people[$i % 10]]);
                DB::table('task_followers')->insert(['id' => (string) Str::uuid(), 'task_id' => $id, 'user_id' => $people[($i + 1) % 10]]);
                if ($i >= 40 && $i % 5 === 0) DB::table('task_dependencies')->insert(['id' => (string) Str::uuid(), 'task_id' => $id, 'depends_on_task_id' => $tasks[$i - 40]]);
                $tasks[] = $id;
            }
            // Clear only isolated monitoring tables in this in-memory test DB.
            DB::table('monitoring_events')->delete();
            DB::table('monitoring_records')->delete();
            DB::table('monitoring_capture_states')->delete();
            $measure('initial', $size);
            $this->assertSame($size + 60, DB::table('monitoring_records')->where('connection_id', $connection->id)->count());
            $measure('unchanged', $size);
            $this->assertDatabaseCount('monitoring_events', 0);
            $changed = array_slice($tasks, 0, 10);
            DB::table('tasks')->whereIn('id', $changed)->update(['priority' => $size === 1000 ? 'low' : 'urgent']);
            $measure('ten_changes', $size);
            $this->assertDatabaseCount('monitoring_events', 10);
            foreach (DB::table('monitoring_events')->get() as $event) {
                $this->assertContains($event->entity_id, $changed);
                $this->assertSame('tasks', $event->module);
                $this->assertSame('updated', $event->event_type);
                $this->assertSame(['priority', 'details'], json_decode($event->changed_fields, true));
            }
            // Compare persisted hashes to the unbatched reference serializer
            // outside timed intervals, including both changed and unchanged rows.
            $records = app(\App\Services\MonitoringRecords::class);
            foreach (['clients', 'projects', 'tasks'] as $module) {
                $query = $records->query($connection, $module);
                if ($module === 'tasks') {
                    $query->whereIn('id', [...$changed, ...array_slice($tasks, -10)]);
                }
                foreach ($query->get() as $row) {
                    $expected = array_map(fn ($value) => hash_hmac('sha256', json_encode($value, JSON_THROW_ON_ERROR), config('app.key')), $records->serialize($connection, $module, $row, $user->id));
                    $actual = DB::table('monitoring_records')->where('connection_id', $connection->id)->where('module', $module)->where('entity_id', $row->id)->value('payload');
                    $this->assertSame($expected, json_decode($actual, true));
                }
            }
        }
    }
}
