<?php

namespace Tests\Feature;

use App\Models\ApiConnection;
use App\Models\User;
use App\Services\MonitoringAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_scope_and_client_isolation(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $id = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $id, 'name' => 'Authorized', 'notes' => 'private']);
        $other = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $other, 'name' => 'Restricted']);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read', 'monitoring:tasks:read'], 'access_policy' => ['clients' => ['all' => false, 'ids' => [$id]], 'projects' => ['all' => true], 'users' => ['ids' => [$user->id]]]]);
        $token = $c->createToken('Dotta', $c->scopes, $c->expires_at);
        $url = '/api/v1/monitoring';
        $this->getJson($url.'/snapshot')->assertUnauthorized();
        $this->withToken($token->plainTextToken)->getJson($url.'/snapshot')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $id)->assertJsonMissingPath('data.0.details.notes');
        $this->getJson($url.'/items/clients/'.$other)->assertNotFound();
        $this->getJson($url.'/snapshot?modules=calendar')->assertForbidden();
        $project = (string) Str::uuid();
        DB::table('projects')->insert(['id' => $project, 'name' => 'Project', 'client_id' => $id]);
        $task = (string) Str::uuid();
        DB::table('tasks')->insert(['id' => $task, 'title' => 'Task', 'project_id' => $project, 'client_id' => $id, 'due_date' => '2026-12-01', 'description' => 'secret']);
        DB::table('task_assignees')->insert(['id' => (string) Str::uuid(), 'task_id' => $task, 'user_id' => $user->id]);
        $this->getJson($url.'/snapshot?modules=tasks&assigned_to_me=1&from=2026-12-11')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $task)->assertJsonPath('data.0.due_at', '2026-12-01')->assertJsonMissingPath('data.0.details.description');
        $hiddenProject = (string) Str::uuid();
        $hiddenTask = (string) Str::uuid();
        DB::table('projects')->insert(['id' => $hiddenProject, 'name' => 'Hidden project', 'client_id' => $other]);
        DB::table('tasks')->insert(['id' => $hiddenTask, 'title' => 'Hidden task', 'project_id' => $hiddenProject, 'client_id' => $other]);
        $this->getJson($url.'/items/tasks/'.$hiddenTask)->assertNotFound();
        $this->getJson($url.'/snapshot?modules=tasks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $task);
        $this->getJson('/api/v1/clients')->assertForbidden();
        $this->getJson($url.'/events')->assertStatus(503);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $cursor = $this->getJson($url.'/snapshot?modules=tasks')->assertOk()->json('events_cursor');
        DB::table('tasks')->where('id', $task)->update(['status' => 'done']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $events = $this->getJson($url.'/events?modules=tasks&cursor='.urlencode($cursor))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'done')->assertJsonPath('data.0.event_type', 'tasks.updated');
        $this->getJson($url.'/events?modules=tasks&cursor='.urlencode($events->json('next_cursor')))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'/events?modules=clients&cursor='.urlencode($cursor))->assertStatus(410);
        $cursor = $events->json('next_cursor');
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_events', 1);
        DB::table('tasks')->where('id', $task)->update(['status' => 'in_progress']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $reopened = $this->getJson($url.'/events?modules=tasks&cursor='.urlencode($cursor))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'in_progress')->assertJsonPath('data.0.event_type', 'tasks.updated');
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_events', 2);
        DB::table('tasks')->where('id', $task)->delete();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->getJson($url.'/events?modules=tasks&cursor='.urlencode($reopened->json('next_cursor')))->assertOk()->assertJsonPath('data.0.event_type', 'tasks.removed_from_view')->assertJsonMissingPath('data.0.title');
        $this->assertDatabaseMissing('monitoring_records', ['entity_id' => $task]);
        $this->getJson($url.'/health')->assertOk()->assertJsonPath('data.0.email_feed', 'not_configured');
        $sources = app(\App\Services\MonitoringHealth::class)->sources(['calendar', 'requests'], $user->id);
        $this->assertCount(5, $sources);
        foreach (MonitoringAccess::MODULES as $module) {
            app(\App\Services\MonitoringRecords::class)->query($c, $module)->limit(1)->get();
        }
        $this->get('/developers/monitoring')->assertOk();
        $this->getJson('/developers/monitoring-openapi.json')->assertOk()->assertJsonPath('paths./monitoring/snapshot.get.summary', 'Monitoraggio Dotta: snapshot');
        $token->accessToken->delete();
        $this->getJson($url.'/snapshot')->assertUnauthorized();
    }
    public function test_reference_user_without_superadmin_has_only_explicit_role_and_record_grants(): void
    {
        $owner = User::factory()->create();
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert([
            ['id' => (string) Str::uuid(), 'user_id' => $owner->id, 'role' => 'superadmin'],
            ['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'editor'],
        ]);
        DB::table('role_permissions')->where('role', 'editor')->where('permission', 'clients.view')->update(['allowed' => true]);
        $client = (string) Str::uuid();
        $other = (string) Str::uuid();
        DB::table('clients')->insert([['id' => $client, 'name' => 'Allowed'], ['id' => $other, 'name' => 'Hidden']]);
        $project = (string) Str::uuid();
        DB::table('projects')->insert(['id' => $project, 'name' => 'Assigned', 'client_id' => $client]);
        DB::table('project_followers')->insert(['id' => (string) Str::uuid(), 'project_id' => $project, 'user_id' => $user->id]);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $owner->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read', 'monitoring:smtp:read'], 'access_policy' => ['clients' => ['all' => true], 'projects' => ['all' => true], 'users' => ['ids' => [$user->id]]]]);
        $this->withToken($c->createToken('Dotta', $c->scopes, $c->expires_at)->plainTextToken);
        $this->getJson('/api/v1/monitoring/snapshot?modules=clients')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $client);
        $this->getJson('/api/v1/monitoring/items/clients/'.$other)->assertNotFound();
        $this->getJson('/api/v1/monitoring/snapshot?modules=smtp')->assertForbidden();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $cursor = $this->getJson('/api/v1/monitoring/snapshot?modules=clients')->assertOk()->json('events_cursor');
        DB::table('role_permissions')->where('role', 'editor')->where('permission', 'clients.view')->update(['allowed' => false]);
        $this->getJson('/api/v1/monitoring/snapshot?modules=clients')->assertForbidden();
        $this->getJson('/api/v1/monitoring/events?cursor='.urlencode($cursor))->assertStatus(410);
    }

    public function test_email_defaults_disabled_and_preview_never_sends(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:clients:read'], 'access_policy' => ['clients' => ['ids' => []]]]);
        $this->actingAs($user)->getJson(route('settings.api-connections.monitoring-email.show', $c->id))->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('transport_enabled', false);
        $this->getJson(route('settings.api-connections.monitoring-email.preview', ['id' => $c->id, 'kind' => 'snapshot']))->assertOk()->assertJsonPath('schema_version', '1.0');
        $this->patchJson(route('settings.api-connections.monitoring-email.update', $c->id), ['enabled' => true])->assertOk();
        $this->artisan('monitoring:email snapshot')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertDatabaseCount('monitoring_email_deliveries', 0);
    }

    public function test_smtp_and_wordpress_metadata_never_include_credentials_and_email_deduplicates(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $client = (string) Str::uuid();
        $project = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $client, 'name' => 'Client']);
        DB::table('projects')->insert(['id' => $project, 'name' => 'Project', 'client_id' => $client]);
        $job = (string) Str::uuid();
        DB::table('wordpress_provisionings')->insert(['id' => $job, 'project_id' => $project, 'client_id' => $client, 'folder_slug' => 'private-folder', 'site_url' => 'https://example.invalid', 'encrypted_database_password' => 'SECRET_TEST_VALUE', 'log' => 'SECRET_TEST_VALUE']);
        $smtp = (string) Str::uuid();
        DB::table('smtp_provision_operations')->insert(['id' => $smtp, 'user_id' => $user->id, 'domain' => 'example.invalid', 'local_part' => 'private', 'password_encrypted' => 'SECRET_TEST_VALUE']);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:wordpress:read', 'monitoring:smtp:read'], 'access_policy' => ['clients' => ['ids' => [$client]], 'projects' => ['ids' => [$project]], 'users' => ['ids' => [$user->id]]]]);
        $this->withToken($c->createToken('Dotta', $c->scopes, $c->expires_at)->plainTextToken);
        $response = $this->getJson('/api/v1/monitoring/snapshot')->assertOk()->assertJsonCount(2, 'data');
        $this->assertStringNotContainsString('SECRET_TEST_VALUE', $response->getContent());
        $this->assertStringNotContainsString('private-folder', $response->getContent());
        $this->artisan('monitoring:capture')->assertSuccessful();
        $lock = \Illuminate\Support\Facades\Cache::lock('monitoring:capture', 300);
        $this->assertTrue($lock->get());
        DB::table('wordpress_provisionings')->where('id', $job)->update(['status' => 'completed']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_events', 0);
        $lock->release();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_events', 1);
        config(['monitoring.email.enabled' => true, 'monitoring.email.from' => 'monitoring@lu3g.it', 'monitoring.email.smtp.host' => 'example.invalid', 'monitoring.email.smtp.username' => 'test', 'monitoring.email.smtp.password' => 'test']);
        DB::table('monitoring_email_settings')->insert(['connection_id' => $c->id, 'enabled' => true]);
        $message = \Mockery::mock();
        $message->shouldReceive('from')->once()->with('monitoring@lu3g.it')->andReturnSelf();
        $message->shouldReceive('to')->once()->with(MonitoringAccess::EMAIL)->andReturnSelf();
        $message->shouldReceive('subject')->once()->andReturnSelf();
        $message->shouldReceive('attachData')->twice()->withArgs(fn ($data, $name, $options) => str_starts_with($name, 'centro-monitoring') && !str_contains($data, 'SECRET_TEST_VALUE'))->andReturnSelf();
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->andReturnUsing(function ($body, $callback) use ($message) { $callback($message); return new \stdClass(); });
        \Illuminate\Support\Facades\Mail::shouldReceive('build')->once()->andReturn($mailer);
        $this->artisan('monitoring:email events')->assertSuccessful();
        $this->artisan('monitoring:email events')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_email_deliveries', 1);
    }

    public function test_adv_records_are_excluded_and_polling_does_not_change_business_rows(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $client = (string) Str::uuid();
        $project = (string) Str::uuid();
        $adv = (string) Str::uuid();
        $task = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $client, 'name' => 'Client']);
        DB::table('services')->insert(['id' => $adv, 'name' => 'ADV']);
        DB::table('projects')->insert(['id' => $project, 'client_id' => $client, 'name' => 'Project']);
        DB::table('tasks')->insert(['id' => $task, 'title' => 'Advertisement', 'client_id' => $client, 'project_id' => $project, 'service_id' => $adv]);
        $c = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read', 'monitoring:tasks:read'], 'access_policy' => ['clients' => ['all' => true], 'projects' => ['all' => true], 'users' => ['all' => true]]]);
        $this->withToken($c->createToken('Dotta', $c->scopes, $c->expires_at)->plainTextToken);
        $this->getJson('/api/v1/monitoring/snapshot?modules=tasks')->assertOk()->assertJsonCount(0, 'data');
        $before = (array) DB::table('tasks')->where('id', $task)->first();
        $connection = (array) DB::table('api_connections')->where('id', $c->id)->first();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertSame($before, (array) DB::table('tasks')->where('id', $task)->first());
        $this->assertSame($connection, (array) DB::table('api_connections')->where('id', $c->id)->first());
    }

    public function test_schedules_are_disabled_by_default_and_capture_interval_is_five_minutes(): void
    {
        $this->assertFalse(config('monitoring.capture.enabled'));
        $this->assertSame(5, config('monitoring.capture.interval_minutes'));
        $this->assertFalse(config('monitoring.email.enabled'));
        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $monitoring = collect($schedule->events())->filter(fn ($event) => str_contains($event->command ?? '', 'monitoring:'));
        $this->assertCount(4, $monitoring);
        foreach ($monitoring as $event) $this->assertFalse($event->filtersPass(app()));
        $capture = $monitoring->first(fn ($event) => str_contains($event->command, 'monitoring:capture'));
        $this->assertSame('*/5 * * * *', $capture->expression);
        config(['monitoring.capture.enabled' => true]);
        $this->assertTrue($capture->filtersPass(app()));
        foreach ($monitoring->reject(fn ($event) => $event === $capture) as $event) $this->assertFalse($event->filtersPass(app()));
    }

    public function test_source_health_stale_error_and_missing_configuration(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('google_calendar_settings')->insert(['id' => 1, 'enabled' => true, 'last_synced_at' => now()->subDays(2)]);
        $health = app(\App\Services\MonitoringHealth::class);
        $sources = collect($health->sources(['calendar'], $user->id))->keyBy('module');
        $this->assertSame('stale', $sources['google_calendar']['status']);
        $this->assertSame('not_configured', $sources['teamleader']['status']);
        DB::table('google_calendar_settings')->where('id', 1)->update(['last_error' => 'PRIVATE_TEST_VALUE']);
        $sources = collect($health->sources(['calendar'], $user->id))->keyBy('module');
        $this->assertSame('error', $sources['google_calendar']['status']);
        $this->assertSame('sync_failed', $sources['google_calendar']['error_code']);
        $this->assertStringNotContainsString('PRIVATE_TEST_VALUE', json_encode($sources));
        DB::table('google_calendar_settings')->where('id', 1)->update(['last_error' => null, 'last_synced_at' => now()->subMinute()]);
        $this->assertSame('ok', collect($health->sources(['calendar'], $user->id))->keyBy('module')['google_calendar']['status']);
    }

    public function test_capture_interval_configuration_accepts_uniform_cron_intervals_and_falls_back_safely(): void
    {
        $repository = \Illuminate\Support\Env::getRepository();
        $key = 'MONITORING_CAPTURE_INTERVAL_MINUTES';
        $previous = $repository->get($key);
        try {
            foreach (['15' => 15, '60' => 60, '0' => 5, '7' => 5, 'bad' => 5] as $input => $expected) {
                $repository->set($key, (string) $input);
                $configuration = require config_path('monitoring.php');
                $this->assertSame($expected, $configuration['capture']['interval_minutes']);
            }
        } finally {
            if ($previous === null) $repository->clear($key); else $repository->set($key, $previous);
        }
    }

    public function test_single_email_uses_authorized_corporate_starttls_without_enabling_flags_or_resending(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $client = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $client, 'name' => 'Authorized test']);
        $connection = ApiConnection::create(['name' => 'Dotta', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read','monitoring:clients:read'], 'access_policy' => ['clients' => ['ids' => [$client]]]]);
        DB::table('email_settings')->insert(['id' => (string) Str::uuid(), 'smtp_enabled' => true, 'smtp_secure' => true, 'smtp_host' => 'example.invalid', 'smtp_port' => 587, 'smtp_from_email' => 'centro@lu3g.com', 'smtp_username' => 'centro@lu3g.com', 'smtp_password' => 'SYNTHETIC_SECRET']);
        config(['monitoring.email.source' => 'centro', 'monitoring.email.from' => 'centro@lu3g.com']);
        $original = config('mail');
        $resolved = app(\App\Services\MonitoringSmtpTransport::class)->resolve();
        $this->assertSame('smtp', $resolved['smtp']['scheme']);
        $this->assertTrue($resolved['smtp']['require_tls']);
        $this->assertSame($original, config('mail'));
        $preview = app(\App\Services\MonitoringEmail::class)->preview($connection, 'snapshot')['data'];
        $hash = hash('sha256', json_encode(['data' => $preview['data'], 'has_more' => $preview['has_more']], JSON_THROW_ON_ERROR));
        $message = \Mockery::mock();
        $message->shouldReceive('from')->once()->with('centro@lu3g.com')->andReturnSelf();
        $message->shouldReceive('to')->once()->with(MonitoringAccess::EMAIL)->andReturnSelf();
        $message->shouldReceive('subject')->once()->with('[CENTRO MONITORING] TEST')->andReturnSelf();
        $message->shouldReceive('attachData')->twice()->withArgs(fn ($data, $name, $options) => !str_contains($data,'SYNTHETIC_SECRET') && ($name === 'centro-monitoring.json' ? json_decode($data,true)['total_records'] === 1 : json_decode($data,true)['data'] === $preview['data']))->andReturnSelf();
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->andReturnUsing(function ($body,$callback) use ($message) { $callback($message); return new \stdClass(); });
        \Illuminate\Support\Facades\Mail::shouldReceive('build')->once()->withArgs(fn ($smtp) => $smtp['require_tls'] === true && $smtp['port'] === 587)->andReturn($mailer);
        $this->artisan('monitoring:email-test', ['connection'=>$connection->id,'--preview-hash'=>'incorrect'])->assertFailed();
        $this->assertDatabaseCount('monitoring_email_deliveries', 0);
        $this->artisan('monitoring:email-test', ['connection'=>$connection->id,'--preview-hash'=>$hash])->assertSuccessful();
        $this->artisan('monitoring:email-test', ['connection'=>$connection->id,'--preview-hash'=>$hash])->assertFailed();
        $this->assertDatabaseCount('monitoring_email_deliveries', 1);
        $this->assertFalse(config('monitoring.capture.enabled'));
        $this->assertFalse(config('monitoring.email.enabled'));
        $this->assertSame($original, config('mail'));
    }

    public function test_password_summary_serializes_and_captures_only_aggregate_metadata(): void
    {
        $user = User::factory()->create(['email' => MonitoringAccess::EMAIL]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $connection = ApiConnection::create(['name' => 'Dotta summary', 'kind' => 'general', 'created_by' => $user->id, 'expires_at' => now()->addDay(), 'scopes' => ['monitoring:read','monitoring:password_summary:read'], 'access_policy' => ['clients' => ['all' => true], 'projects' => ['all' => true], 'users' => ['ids' => [$user->id]]]]);
        $token = $connection->createToken('Dotta', $connection->scopes, $connection->expires_at);
        $response = $this->withToken($token->plainTextToken)->getJson('/api/v1/monitoring/snapshot?modules=password_summary')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.title', 'Riepilogo rotazioni dichiarate');
        $this->assertEquals(0, $response->json('data.0.details.total'));
        $this->assertEquals(0, $response->json('data.0.details.rotation_due'));
        $this->assertEqualsCanonicalizing(['id','total','rotation_due','updated_at'],array_keys($response->json('data.0.details')));
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseHas('monitoring_records',['connection_id'=>$connection->id,'module'=>'password_summary','entity_id'=>$user->id]);
    }

}
