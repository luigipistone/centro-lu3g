<?php

namespace Tests\Feature;

use App\Models\ApiConnection;
use App\Models\User;
use App\Services\MonitoringAccess;
use App\Services\MonitoringEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringEmailPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_snapshot_and_event_cursor_across_pages_and_failed_delivery(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $ids = [];
        for ($i = 0; $i < 205; $i++) {
            $ids[] = $id = (string) Str::uuid();
            DB::table('clients')->insert(['id' => $id, 'name' => 'Client '.$i, 'notes' => 'PRIVATE_NOTE']);
        }
        $hidden = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $hidden, 'name' => 'OUTSIDE_SCOPE']);
        $project = (string) Str::uuid();
        DB::table('projects')->insert(['id' => $project, 'name' => 'Project', 'client_id' => $ids[0]]);
        $task = (string) Str::uuid();
        DB::table('tasks')->insert(['id' => $task, 'title' => 'password: SYNTHETIC_SECRET', 'project_id' => $project, 'client_id' => $ids[0], 'due_date' => now()->toDateString()]);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read', 'monitoring:projects:read', 'monitoring:tasks:read'], 'access_policy' => ['clients' => ['ids' => $ids], 'projects' => ['all' => true], 'users' => ['ids' => [$user->id]]]]);
        $service = app(MonitoringEmail::class);
        $snapshot = $service->preview($c, 'snapshot');
        $manifest = $snapshot['manifest'];
        $this->assertTrue($manifest['complete']);
        $this->assertFalse($manifest['truncated']);
        $this->assertFalse($manifest['has_more']);
        $this->assertSame(['tasks' => 1, 'projects' => 1, 'clients' => 205], $manifest['module_counts']);
        $this->assertSame(207, $manifest['total_records']);
        $this->assertCount(5, $snapshot['parts']);
        $this->assertSame('tasks', array_values($snapshot['parts'])[0]['module']);
        foreach ($snapshot['parts'] as $part) {
            $this->assertSame($manifest['report_id'], $part['report_id']);
            $this->assertLessThanOrEqual(100, count($part['data']));
        }
        $this->assertSame(1, $manifest['redacted_records']);
        foreach (['PRIVATE_NOTE', 'OUTSIDE_SCOPE', 'SYNTHETIC_SECRET'] as $private) $this->assertStringNotContainsString($private, json_encode($snapshot));
        $this->artisan('monitoring:capture')->assertSuccessful();
        $fingerprint = $snapshot['fingerprint'];
        // First page disappears from view; later pages must still be processed.
        $eventIds = [];
        for ($i = 0; $i < 305; $i++) {
            $eventIds[] = DB::table('monitoring_events')->insertGetId(['connection_id' => $c->id, 'module' => 'clients', 'entity_id' => $i < 100 ? $hidden : $ids[$i-100], 'event_type' => 'updated', 'changed_fields' => '[]', 'changed_at' => now()]);
        }
        $events = $service->preview($c, 'events');
        $this->assertSame(205, $events['manifest']['total_records']);
        $this->assertSame(100, $events['manifest']['suppressed_out_of_scope_events']);
        $this->assertSame((int) $eventIds[304], $events['last_event_id']);
        $this->assertSame(array_map('intval', array_slice($eventIds, 100)), array_map('intval', array_column($events['data']['data'], 'event_id')));
        config(['monitoring.email.enabled' => true, 'monitoring.email.from' => 'monitoring@lu3g.it', 'monitoring.email.smtp.host' => 'example.invalid', 'monitoring.email.smtp.username' => 'test', 'monitoring.email.smtp.password' => 'test']);
        DB::table('monitoring_email_settings')->insert(['connection_id' => $c->id, 'enabled' => true]);
        $identity = ['connection_id' => $c->id, 'kind' => 'events'];
        DB::table('monitoring_email_deliveries')->insert([...$identity, 'fingerprint' => $fingerprint, 'last_event_id' => $eventIds[49]]);
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->andReturn(null);
        Mail::shouldReceive('build')->once()->andReturn($mailer);
        $service->deliver($c, 'events');
        $this->assertDatabaseHas('monitoring_email_deliveries', [...$identity, 'last_event_id' => $eventIds[49], 'error_code' => 'delivery_failed']);
        DB::table('monitoring_email_deliveries')->where($identity)->update(['last_attempt_at' => now()->subHour()]);
        $message = \Mockery::mock();
        foreach (['from', 'to', 'subject'] as $method) $message->shouldReceive($method)->once()->andReturnSelf();
        $attachments = [];
        $message->shouldReceive('attachData')->times(4)->andReturnUsing(function ($json, $name) use (&$attachments, $message) { $attachments[$name] = json_decode($json, true); return $message; });
        $successful = \Mockery::mock();
        $successful->shouldReceive('raw')->once()->andReturnUsing(function ($body, $callback) use ($message) { $callback($message); return new \stdClass(); });
        Mail::shouldReceive('build')->once()->andReturn($successful);
        $service->deliver($c, 'events');
        $this->assertDatabaseHas('monitoring_email_deliveries', [...$identity, 'last_event_id' => $eventIds[304], 'error_code' => null, 'dedupe_key' => (string) $eventIds[304]]);
        $this->assertSame(205, $attachments['centro-monitoring.json']['total_records']);
        $service->deliver($c, 'events'); // No duplicate.
        $hiddenEvent = DB::table('monitoring_events')->insertGetId(['connection_id' => $c->id, 'module' => 'clients', 'entity_id' => $hidden, 'event_type' => 'updated', 'changed_fields' => '[]', 'changed_at' => now()]);
        $service->deliver($c, 'events'); // Hidden-only page advances without email.
        $this->assertDatabaseHas('monitoring_email_deliveries', [...$identity, 'last_event_id' => $hiddenEvent]);
    }
}
