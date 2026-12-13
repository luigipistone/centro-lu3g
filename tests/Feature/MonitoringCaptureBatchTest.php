<?php

namespace Tests\Feature;

use App\Models\ApiConnection;
use App\Models\User;
use App\Services\MonitoringAccess;
use App\Services\MonitoringCaptureBatch;
use App\Services\MonitoringRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringCaptureBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_preserves_reference_serialization_hashes_and_event_diffs(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        $other = User::factory()->create();
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $client = (string) Str::uuid();
        $outside = (string) Str::uuid();
        DB::table('clients')->insert([['id' => $client, 'name' => 'Visible'], ['id' => $outside, 'name' => 'Hidden']]);
        $project = (string) Str::uuid();
        $empty = (string) Str::uuid();
        $hidden = (string) Str::uuid();
        DB::table('projects')->insert([['id' => $project, 'client_id' => $client, 'name' => 'Visible'], ['id' => $empty, 'client_id' => $client, 'name' => 'Empty'], ['id' => $hidden, 'client_id' => $outside, 'name' => 'Hidden']]);
        $create = function ($pid, $cid, $status = 'todo', $type = 'task') {
            $id = (string) Str::uuid();
            DB::table('tasks')->insert(['id' => $id, 'project_id' => $pid, 'client_id' => $cid, 'title' => 'Synthetic', 'status' => $status, 'task_type' => $type, 'due_date' => now('Europe/Rome')->subDay()->toDateString()]);
            return $id;
        };
        $a = $create($project, $client);
        $b = $create($project, $client, 'done');
        $c = $create($project, $client);
        $h = $create($hidden, $outside);
        $meeting = $create($project, $client, 'todo', 'meeting');
        foreach ([$a, $b, $meeting] as $id) {
            foreach (['task_assignees', 'task_followers'] as $table) {
                foreach ([$user->id, $other->id] as $uid) DB::table($table)->insert(['id' => (string) Str::uuid(), 'task_id' => $id, 'user_id' => $uid]);
            }
        }
        foreach ([[$a, $b], [$a, $h], [$c, $a]] as [$task, $dep]) {
            DB::table('task_dependencies')->insert(['id' => (string) Str::uuid(), 'task_id' => $task, 'depends_on_task_id' => $dep]);
        }
        $item = DB::table('inventory_items')->where('type', 'physical')->value('id');
        DB::table('inventory_units')->insert(['id' => (string) Str::uuid(), 'item_id' => $item, 'assigned_user_id' => $user->id]);
        $connection = ApiConnection::create(['name' => 'Batch parity', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read', 'monitoring:projects:read', 'monitoring:tasks:read', 'monitoring:calendar:read', 'monitoring:inventory:read'], 'access_policy' => ['clients' => ['ids' => [$client]], 'projects' => ['all' => true], 'users' => ['ids' => [$user->id]]]]);
        $records = app(MonitoringRecords::class);
        $batch = app(MonitoringCaptureBatch::class);
        $reference = function () use ($records, $batch, $connection, $user) {
            $result = [];
            $modules = MonitoringAccess::allowedModules($connection, $user->id);
            foreach ($modules as $module) {
                $rows = $records->query($connection, $module)->orderBy('id')->get();
                foreach ($rows->chunk(2) as $page) {
                    $loaded = $batch->load($connection, $module, $page, $user->id, MonitoringAccess::role($user->id), $modules);
                    foreach ($page as $row) {
                        $old = $records->serialize($connection, $module, $row, $user->id);
                        $this->assertSame($old, $records->serialize($connection, $module, $row, $user->id, $loaded[$row->id]));
                        $result[$module.':'.$row->id] = array_map(fn ($value) => hash_hmac('sha256', json_encode($value, JSON_THROW_ON_ERROR), config('app.key')), $old);
                    }
                }
            }
            return $result;
        };
        $hashes = fn () => DB::table('monitoring_records')->where('connection_id', $connection->id)->get()->mapWithKeys(fn ($row) => [$row->module.':'.$row->entity_id => json_decode($row->payload, true)])->sortKeys()->all();
        $before = $reference();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertSame(collect($before)->sortKeys()->all(), $hashes());
        $this->assertDatabaseCount('monitoring_events', 0);
        DB::table('tasks')->where('id', $a)->update(['status' => 'done']);
        DB::table('task_assignees')->where('task_id', $a)->where('user_id', $user->id)->delete();
        DB::table('tasks')->where('id', $b)->delete();
        $create($project, $client);
        $after = $reference();
        $expected = [];
        foreach ($after as $key => $data) {
            $previous = $before[$key] ?? null;
            $changed = $previous ? array_keys(array_filter($data, fn ($v, $k) => $v !== ($previous[$k] ?? null), ARRAY_FILTER_USE_BOTH)) : [];
            if (!$previous || $changed) $expected[$key] = [$previous ? 'updated' : 'created', $changed];
        }
        foreach (array_diff_key($before, $after) as $key => $_) $expected[$key] = ['removed_from_view', []];
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertSame(collect($after)->sortKeys()->all(), $hashes());
        $events = DB::table('monitoring_events')->get()->mapWithKeys(fn ($event) => [$event->module.':'.$event->entity_id => [$event->event_type, json_decode($event->changed_fields, true)]])->sortKeys()->all();
        $this->assertSame(collect($expected)->sortKeys()->all(), $events);
        $count = DB::table('monitoring_events')->count();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_events', $count);
        // A blocker on the first page must still affect the last page, even
        // when only the relationship changes and neither task is touched.
        $ids = [];
        for ($i = 0; $i < 201; $i++) $ids[] = $create($project, $client);
        sort($ids, SORT_STRING);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $cursor = DB::table('monitoring_events')->max('id');
        DB::table('task_dependencies')->insert(['id' => (string) Str::uuid(), 'task_id' => $ids[200], 'depends_on_task_id' => $ids[0]]);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $updates = DB::table('monitoring_events')->where('id', '>', $cursor)->where('module', 'tasks')->get();
        $this->assertCount(1, $updates);
        $this->assertSame($ids[200], $updates->first()->entity_id);
        $this->assertContains('blocked', json_decode($updates->first()->changed_fields, true));
        $this->assertSame(hash_hmac('sha256', 'true', config('app.key')), $hashes()['tasks:'.$ids[200]]['blocked']);

        // Non-superadmin relation visibility must still match the original.
        DB::table('user_roles')->where('user_id', $user->id)->update(['role' => 'editor']);
        DB::table('role_permissions')->where('role', 'editor')->whereIn('permission', ['clients.view', 'projects.view', 'tasks.view', 'calendar.view', 'inventory.view'])->update(['allowed' => true]);
        DB::table('project_followers')->insert(['id' => (string) Str::uuid(), 'project_id' => $project, 'user_id' => $user->id]);
        $this->assertNotEmpty($reference());
    }
}
