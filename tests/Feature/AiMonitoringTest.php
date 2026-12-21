<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AiMonitoringAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic private agent password';

    private const OWNER_PASSWORD = 'synthetic owner password';

    private function user(string $role = 'editor'): User
    {
        $u = User::factory()->create(['password' => Hash::make(self::OWNER_PASSWORD)]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $u->id, 'role' => $role]);

        return $u;
    }

    private function fixture(): array
    {
        $a = $this->user();
        $b = $this->user();
        DB::table('role_permissions')->where('role', 'editor')->whereIn('permission', ['clients.view', 'projects.view', 'tasks.view'])->update(['allowed' => true]);
        $clients = [];
        $projects = [];
        foreach ([$a, $b] as $owner) {
            $clients[] = $cid = (string) Str::uuid();
            $projects[] = $pid = (string) Str::uuid();
            DB::table('clients')->insert(['id' => $cid, 'name' => 'Client '.$cid, 'notes' => 'PRIVATE_BODY']);
            DB::table('projects')->insert(['id' => $pid, 'client_id' => $cid, 'name' => 'Project '.$pid]);
            DB::table('project_followers')->insert(['id' => (string) Str::uuid(), 'project_id' => $pid, 'user_id' => $owner->id]);
        }

        return [$a, $b, $clients, $projects];
    }

    private function data(string $name = 'Agent', array $modules = ['clients', 'projects']): array
    {
        return ['name' => $name, 'modules' => $modules, 'clients_all' => true, 'projects_all' => true, 'expires_at' => now()->addMonth()->toDateString(), 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'current_password' => self::OWNER_PASSWORD];
    }

    private function create(User $u, string $name = 'Agent', array $modules = ['clients', 'projects'], bool $withoutExpiry = false): string
    {
        $previous = config('monitoring.ai.allow_no_expiration');
        if ($withoutExpiry) {
            config(['monitoring.ai.allow_no_expiration' => true]);
        }
        try {
            $this->actingAs($u)->post('/monitoring/ai/connections', $this->data($name, $modules) + ['expiration_mode' => $withoutExpiry ? 'never' : 'dated'])->assertRedirect(route('monitoring.ai.manage'));
        } finally {
            config(['monitoring.ai.allow_no_expiration' => $previous]);
        }

        return DB::table('ai_monitoring_connections')->where('owner_id', $u->id)->where('name', $name)->value('id');
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        $this->app['session']->flush();
    }

    private function browser(string $id): string
    {
        $this->guest();
        $response = $this->post("/monitoring/ai/agents/$id/login", ['password' => self::PASSWORD])->assertRedirect(route('monitoring.ai.portal', $id));
        $cookie = $response->getCookie(AiMonitoringAccess::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());

        return $cookie->getValue();
    }

    public function test_search_and_related_details_keep_the_owner_and_connection_scopes(): void
    {
        [$owner, , $clients, $projects] = $this->fixture();
        DB::table('clients')->whereIn('id', $clients)->update(['name' => 'Livellara']);
        DB::table('clients')->where('id', $clients[0])->update(['vat_number' => 'IT00000000000']);
        $task = (string) Str::uuid();
        $blocker = (string) Str::uuid();
        foreach ([$task => 'Consegna', $blocker => 'Revisione'] as $id => $title) {
            DB::table('tasks')->insert(['id' => $id, 'project_id' => $projects[0], 'title' => $title, 'due_date' => '2026-12-20']);
            DB::table('task_assignees')->insert(['id' => (string) Str::uuid(), 'task_id' => $id, 'user_id' => $owner->id]);
        }
        DB::table('task_dependencies')->insert(['id' => (string) Str::uuid(), 'task_id' => $task, 'depends_on_task_id' => $blocker]);
        $file = (string) Str::uuid();
        DB::table('project_files')->insert(['id' => $file, 'project_id' => $projects[0], 'name' => 'Capitolato', 'original_name' => 'capitolato.pdf', 'path' => 'private-path']);

        $contact = (string) Str::uuid();
        $section = (string) Str::uuid();
        DB::table('client_contacts')->insert(['id' => $contact, 'client_id' => $clients[0], 'first_name' => 'Elena', 'last_name' => 'Contatto', 'email' => 'elena@example.test', 'notes' => 'private-note']);
        DB::table('project_sections')->insert(['id' => $section, 'project_id' => $projects[0], 'name' => 'Consegna finale']);
        DB::table('tasks')->where('id',$task)->update(['project_section_id'=>$section]);
        DB::table('clients')->where('id',$clients[0])->update(['parent_client_id'=>$clients[1]]);
        $connection = $this->create($owner, 'Research', ['clients', 'projects', 'tasks', 'project_files', 'client_contacts', 'project_sections']);
        $cookie = $this->browser($connection);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $cookie);
        $base = "/monitoring/ai/agents/$connection/data";
        $this->getJson("$base/snapshot?q=Livellara")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $clients[0])
            ->assertJsonMissingPath('data.0.details.vat_number');
        $this->getJson("$base/items/clients/".$clients[0])->assertOk()
            ->assertJsonPath('data.0.details.vat_number', 'IT00000000000')->assertJsonMissingPath('data.0.details.notes');
        $this->getJson("$base/items/clients/".$clients[1])->assertNotFound();
        $this->getJson("$base/snapshot?modules=projects&client_id=".$clients[0])
            ->assertOk()->assertJsonPath('data.0.entity_id', $projects[0]);
        $page = $this->getJson("$base/snapshot?modules=tasks&limit=1&project_id=".$projects[0])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('has_more', true);
        $this->getJson("$base/snapshot?modules=tasks&limit=1&project_id=".$projects[0].'&cursor='.urlencode($page->json('next_cursor')))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('has_more', false);
        $this->getJson("$base/items/tasks/$task")->assertOk()
            ->assertJsonPath('data.0.due_at', '2026-12-20')->assertJsonPath('data.0.blocked', true)
            ->assertJsonPath('data.0.details.assignees_names.0', $owner->name)
            ->assertJsonPath('data.0.details.dependency_ids.0', $blocker);
        $this->getJson("$base/snapshot?modules=project_files&client_id=".$clients[0])
            ->assertOk()->assertJsonPath('data.0.entity_id', $file)->assertJsonMissingPath('data.0.details.path');
        $this->getJson("$base/snapshot?modules=tasks&from=2026-12-21&strict_period=1")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base/items/client_contacts/$contact")->assertOk()
            ->assertJsonPath('data.0.details.email', 'elena@example.test')->assertJsonMissingPath('data.0.details.notes');
        $this->getJson("$base/snapshot?modules=project_sections&project_id=".$projects[0])
            ->assertOk()->assertJsonPath('data.0.entity_id', $section);
        $this->getJson("$base/items/tasks/$task")->assertOk()->assertJsonPath('data.0.details.section_name','Consegna finale');
        $this->getJson("$base/snapshot?modules=tasks&section_id=$section")->assertOk()
            ->assertJsonCount(1,'data')->assertJsonPath('data.0.entity_id',$task);
        $this->getJson("$base/items/clients/$clients[0]")->assertOk()->assertJsonPath('data.0.details.parent_client_id',null);
        $this->getJson("$base/snapshot?modules=clients&parent_client_id=$clients[1]")->assertOk()->assertJsonCount(0,'data');
    }

    public function test_live_attendance_mcp_is_scoped_and_uses_report_minutes(): void
    {
        $owner = $this->user('superadmin');
        $other = $this->user();
        DB::table('profiles')->insert([
            'id' => Str::uuid(), 'user_id' => $owner->id, 'weekly_hours' => 20,
            'work_schedule' => json_encode(['tuesday' => 0, 'wednesday' => 6]),
        ]);
        $this->actingAs($owner)->post(route('attendance.holidays.store'), [
            'day' => '2026-10-08', 'name' => 'Festività',
        ])->assertSessionHasNoErrors();
        $this->post(route('attendance.closures.store'), [
            'start_day' => '2026-10-06', 'end_day' => '2026-10-08',
        ])->assertSessionHasNoErrors();
        $id = $this->create($owner, 'Ore', ['closures', 'attendance_reports']);
        $token = $this->parityToken($owner, $id);
        $read = function ($args) use ($token) {
            $result = $this->rpc($token, 'tools/call', ['name' => 'centro_monitoring_snapshot', 'arguments' =>
                $args + ['from' => '2026-10-06', 'to' => '2026-10-08']])->assertOk();
            $this->assertEmpty($result->json('result.isError'));
            return json_decode($result->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        };
        $first = $read(['modules' => 'closures', 'limit' => 1]);
        $this->assertSame('2026-10-07', $read(['modules' => 'closures', 'limit' => 1, 'cursor' => $first['next_cursor']])['data'][0]['day']);
        $rows = $read(['modules' => 'attendance_reports'])['data'];
        $this->assertCount(1, $rows);
        $this->assertSame($owner->id, $rows[0]['entity_id']);
        $this->assertSame(360, $rows[0]['totals']['closure_vacation']);
        $this->assertSame(360, $rows[0]['totals']['vacation']);
        $this->assertSame([0,360,0], array_column($rows[0]['days'], 'vacation'));
        $this->assertArrayNotHasKey('sickness', $rows[0]['totals']);
        $this->assertSame([], $read(['modules' => 'attendance_reports', 'person' => $other->id])['data']);
        $this->assertSame([], $read([])['data']);
        $access = app(AiMonitoringAccess::class);
        $this->assertEmpty(array_intersect(['closures', 'attendance_reports'],
            \App\Services\MonitoringAccess::allowedModules($access->ownerContext($other->id), $other->id)));
    }

    public function test_team_directory_is_limited_to_explicit_user_scope(): void
    {
        $owner = $this->user('superadmin');
        $other = $this->user();
        $connection = $this->create($owner, 'Directory', ['team_directory']);
        $cookie = $this->browser($connection);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $cookie);
        $base = "/monitoring/ai/agents/$connection/data";
        $this->getJson("$base/snapshot?modules=team_directory")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $owner->id);
        $this->getJson("$base/items/team_directory/".$other->id)->assertNotFound();
        $this->getJson("$base/items/team_directory/".$owner->id)->assertOk()
            ->assertJsonMissingPath('data.0.details.email')->assertJsonMissingPath('data.0.details.password');
    }

    public function test_extended_operational_reads_require_scope_and_participation(): void
    {
        [$owner, $other, $clients, $projects] = $this->fixture();
        DB::table('role_permissions')->where('role', 'editor')->where('permission', 'tools.view')->update(['allowed'=>true]);
        $uuid = fn () => (string) Str::uuid();
        $ongoing = $uuid();
        $parent = $uuid();
        $child = $uuid();
        $hidden = $uuid();
        DB::table('tasks')->insert([
            'id'=>$ongoing, 'title'=>'Presidio', 'task_type'=>'ongoing', 'start_date'=>'2026-12-10',
            'due_date'=>'2027-01-20', 'recurring_enabled'=>true, 'recurring_mode'=>'fixed',
            'recurring_interval_unit'=>'month', 'recurring_month_day'=>20,
        ]);
        DB::table('tasks')->insert(['id'=>$parent,'title'=>'Padre','project_id'=>$projects[0]]);
        foreach ([$child=>$projects[0], $hidden=>$projects[1]] as $id=>$project) {
            DB::table('tasks')->insert(['id'=>$id,'title'=>'Figlia','project_id'=>$project,'parent_task_id'=>$parent]);
        }
        foreach ([$ongoing,$parent] as $id) {
            DB::table('task_assignees')->insert(['id'=>$uuid(),'task_id'=>$id,'user_id'=>$owner->id]);
        }
        foreach ([$child,$hidden] as $id) {
            DB::table('drive_attachments')->insert(['id'=>$id,'task_id'=>$id,'name'=>'Allegato','drive_id'=>config('google-drive.shared_drive_id'),
                'file_id'=>'private-file','folder_id'=>'private-folder','folder_name'=>'private-name','size'=>12]);
        }
        $old = $this->create($owner,'Only tasks',['tasks']);
        $attachments = DB::table('drive_attachments')->orderBy('id')->get()->toArray();
        $agent = $this->create($owner,'Extended',['tasks','subtasks','ongoing','drive']);
        $access = app(AiMonitoringAccess::class);
        $oldContext = $access->effective($access->connection($old));
        $this->assertSame(['tasks'], \App\Services\MonitoringAccess::allowedModules($oldContext,$owner->id));
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$this->browser($agent));
        $base = "/monitoring/ai/agents/$agent/data";
        $range = "$base/snapshot?modules=ongoing&from=2026-12-01&to=2026-12-31";
        $this->getJson($range.'&period=active&person='.$owner->id)->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.entity_id',$ongoing);
        $this->getJson($range.'&period=due')->assertOk()->assertJsonCount(0,'data');
        $this->getJson("$base/items/ongoing/$ongoing")->assertOk()->assertJsonPath('data.0.details.recurring_month_day',20);
        $this->getJson("$base/snapshot?modules=ongoing&period=due&from=2027-02-01")->assertOk()->assertJsonCount(0,'data');
        $this->getJson("$base/items/subtasks/$child")->assertOk();
        $this->getJson("$base/items/subtasks/$hidden")->assertNotFound();
        $this->getJson("$base/items/drive/$child")->assertOk()->assertJsonMissingPath('data.0.details.file_id');
        $this->getJson("$base/items/drive/$hidden")->assertNotFound();
        $this->getJson("$base/snapshot?modules=drive")->assertOk()->assertJsonCount(1,'data')
            ->assertJsonPath('sources.0.content_access','metadata_only');
        $this->assertEquals($attachments,DB::table('drive_attachments')->orderBy('id')->get()->toArray());
        config(['google-drive.shared_drive_id'=>'']);
        $this->getJson("$base/snapshot?modules=drive")->assertOk()->assertJsonCount(0,'data')
            ->assertJsonPath('sources.0.status','not_configured');
        DB::table('task_assignees')->where('task_id',$ongoing)->update(['user_id'=>$other->id]);
        $this->getJson("$base/items/ongoing/$ongoing")->assertNotFound();
    }

    public function test_access_log_pages_are_private_and_stable(): void
    {
        [$a, $b] = $this->fixture();
        $mine = $this->create($a);
        $other = $this->create($b);
        $add = fn ($id, $i) => DB::table('ai_monitoring_access_logs')->insert([
            'connection_id' => $id, 'channel' => 'mcp', 'operation' => 'entry-'.$i,
            'status' => 200, 'created_at' => now(),
        ]);
        foreach (range(1, 26) as $i) $add($mine, $i);
        $page = $this->actingAs($a)->get('/monitoring/ai')->assertOk()->assertSee('Carica di più');
        $this->assertSame(range(26, 22), $page->viewData('logs')->pluck('operation')->map(fn ($v) => (int) substr($v, 6))->all());
        $next = $page->viewData('nextLog');
        $add($mine, 27);
        foreach ([range(21, 12), range(11, 2), [1]] as $batch) {
            $result = $this->getJson('/monitoring/ai?logs_before='.$next)->assertOk()->json();
            $this->assertSame(array_map(fn ($i) => 'entry-'.$i, $batch), array_column($result['logs'], 'operation'));
            $next = $result['next'];
        }
        $this->assertNull($next);
        $this->actingAs($b)->get('/monitoring/ai')->assertDontSee('Carica di più');
        $this->getJson('/monitoring/ai?logs_before='.$page->viewData('nextLog'))->assertJsonCount(0, 'logs');
    }

    public function test_owner_management_browser_isolation_and_shared_capture(): void
    {
        [$a,$b,$clients,$projects] = $this->fixture();
        $one = $this->create($a, 'One');
        $two = $this->create($a, 'Two');
        $other = $this->create($b, 'Other');
        $this->actingAs($a)->get('/monitoring/ai')->assertOk()->assertSee('One')->assertDontSee('Other')->assertSee('Navigazione Centro')->assertSee('Centro AI');
        $this->post("/monitoring/ai/connections/$other/revoke")->assertNotFound();
        $bad = $this->data();
        $bad['clients'] = [$clients[1]];
        $bad['clients_all'] = false;
        $this->post('/monitoring/ai/connections', $bad)->assertForbidden();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('ai_monitoring_owners', 2);
        $this->assertDatabaseCount('monitoring_capture_states', 2);
        $cookie = $this->browser($one);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $cookie);
        $this->get("/monitoring/ai/agents/$one")->assertOk()->assertSee('Navigazione Monitoring')->assertDontSee('Navigazione Centro')->assertDontSee(route('dashboard'));
        $this->getJson("/monitoring/ai/agents/$one/data/snapshot?modules=clients")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $clients[0])->assertDontSee('PRIVATE_BODY');
        $this->getJson("/monitoring/ai/agents/$two/data/snapshot")->assertUnauthorized();
        $this->getJson("/monitoring/ai/agents/$one/data/items/clients/".$clients[1])->assertNotFound();
        $this->getJson('/api/v1/clients')->assertUnauthorized();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $snapshot = $this->getJson("/monitoring/ai/agents/$one/data/snapshot?modules=clients")->assertOk();
        DB::table('clients')->where('id', $clients[0])->update(['name' => 'Updated']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->getJson("/monitoring/ai/agents/$one/data/events?modules=clients&cursor=".urlencode($snapshot->json('events_cursor')))->assertOk()->assertJsonCount(1, 'data');
        DB::table('role_permissions')->where('role', 'editor')->where('permission', 'clients.view')->update(['allowed' => false]);
        $this->getJson("/monitoring/ai/agents/$one/data/snapshot")->assertUnauthorized();
    }

    public function test_oauth_only_agent_needs_owner_consent_but_no_portal_password(): void
    {
        [$owner, ,$clients] = $this->fixture();
        $data = $this->data('Direct', ['clients']);
        unset($data['password'], $data['password_confirmation']);
        $this->actingAs($owner)->post('/monitoring/ai/connections', $data)->assertSessionHasErrors('password');
        $this->post('/monitoring/ai/connections', ['current_password'=>'wrong','mcp_only'=>1]+$data)->assertForbidden();
        $this->post('/monitoring/ai/connections', ['mcp_only'=>'1']+$data)->assertRedirect(route('monitoring.ai.manage'));
        $id = DB::table('ai_monitoring_connections')->where('name','Direct')->value('id');
        $this->get('/monitoring/ai')->assertOk()->assertSee('Solo MCP · Portale disattivato');
        $this->guest();
        $this->post("/monitoring/ai/agents/$id/login", ['password'=>self::PASSWORD])->assertUnauthorized();
        $token = $this->parityToken($owner,$id);
        $result = $this->rpc($token,'tools/call',['name'=>'centro_monitoring_snapshot','arguments'=>['modules'=>'clients']]);
        $this->assertSame([$clients[0]],array_column(json_decode($result->json('result.content.0.text'),true)['data'],'entity_id'));
        $this->flushHeaders();
        $this->actingAs($owner)->post("/monitoring/ai/connections/$id",$this->data('Direct',['clients']))->assertRedirect(route('monitoring.ai.manage'));
        $this->rpc($token,'tools/list',[])->assertUnauthorized();
        $this->browser($id);
    }

    public function test_editorial_links_only_return_created_authorized_work(): void
    {
        [$owner, ,$clients,$projects] = $this->fixture();
        DB::table('user_roles')->where('user_id',$owner->id)->update(['role'=>'superadmin']);
        $service = (string) Str::uuid();
        $plan = (string) Str::uuid();
        DB::table('services')->insert(['id'=>$service,'name'=>'SOCIAL']);
        DB::table('client_service_updates')->insert(['id'=>$plan,'service_id'=>$service,'client_id'=>$clients[0],
            'cadence'=>'monthly','report_url'=>'private','notes'=>'hidden']);
        DB::table('clients')->where('id',$clients[1])->update(['parent_client_id'=>$clients[0]]);
        foreach (['meeting','task'] as $type) {
            DB::table('tasks')->insert(['id'=>(string) Str::uuid(),'project_id'=>$projects[0],'client_id'=>$clients[0],
                'task_type'=>$type,'title'=>'Review','service_id'=>$service,'recurring_enabled'=>true,
                'recurring_interval_value'=>1,'recurring_interval_unit'=>'month','due_date'=>'2026-12-10']);
        }
        $agent=$this->create($owner,'Campaign',['clients','editorial','tasks','calendar']);
        $cookie=$this->browser($agent);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$cookie);
        $base="/monitoring/ai/agents/$agent/data";
        $this->getJson("$base/snapshot?modules=clients&parent_client_id=$clients[0]")->assertOk()
            ->assertJsonCount(1,'data')->assertJsonPath('data.0.entity_id',$clients[1]);
        $related=$this->getJson("$base/items/editorial/$plan")->assertOk()
            ->assertJsonMissingPath('data.0.details.report_url')->assertJsonMissingPath('data.0.details.notes')
            ->json('data.0.details.related');
        $this->assertCount(2,$related);
        foreach ($related as $args) {
            $url="$base/snapshot?".http_build_query($args).'&recurring=1&period=due';
            $this->getJson($url)->assertOk()->assertJsonCount(1,'data')
                ->assertJsonPath('data.0.details.task_type',$args['modules']==='calendar'?'meeting':'task');
            $this->getJson($url.'&from=2027-01-01')->assertOk()->assertJsonCount(0,'data');
        }
    }

    public function test_monitoring_read_budget(): void
    {
        [$owner, ,$clients] = $this->fixture();
        DB::table('user_roles')->where('user_id',$owner->id)->update(['role'=>'superadmin']);
        $id = $this->create($owner,'Read benchmark',['projects','tasks']);
        $projects = $tasks = [];
        for ($i=0; $i<100; $i++) {
            $pid = (string) Str::uuid();
            $projects[] = ['id'=>$pid,'client_id'=>$clients[0],'name'=>"Benchmark $i"];
            for ($j=0; $j<10; $j++) {
                $tasks[] = ['id'=>(string) Str::uuid(),'project_id'=>$pid,'client_id'=>$clients[0],'title'=>"Item $j"];
            }
        }
        DB::table('projects')->insert($projects);
        foreach (array_chunk($tasks,100) as $chunk) DB::table('tasks')->insert($chunk);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $token = $this->parityToken($owner,$id);
        $call = function ($tool,$args) use ($token) {
            $result=$this->rpc($token,'tools/call',['name'=>'centro_monitoring_'.$tool,'arguments'=>$args])->assertOk();
            $this->assertEmpty($result->json('result.isError'));
            return json_decode($result->json('result.content.0.text'),true,flags:JSON_THROW_ON_ERROR);
        };
        $cursor=$call('snapshot',['limit'=>1])['events_cursor'];
        DB::table('tasks')->whereIn('id',array_column(array_slice($tasks,0,20),'id'))->update(['title'=>'Updated']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        foreach (['snapshot'=>['modules'=>'projects','q'=>'Benchmark','limit'=>20],'events'=>['cursor'=>$cursor,'limit'=>20]] as $tool=>$args) {
            $times=[];
            for ($i=0;$i<6;$i++) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $start=hrtime(true);
                $result=$call($tool,$args);
                $elapsed=(hrtime(true)-$start)/1e6;
                $queries=count(DB::getQueryLog());
                DB::disableQueryLog();
                $this->assertCount(20,$result['data']);
                if ($i) $times[]=$elapsed;
            }
            sort($times);
            $this->assertLessThan(110,$queries);
            if (getenv('MONITORING_BENCH')) fprintf(STDERR,"%s %d SQL %.2f ms\n",$tool,$queries,$times[2]);
        }
    }

    private function parityToken(User $owner, string $connection, ?array &$refresh = null): string
    {
        $redirect = 'http://127.0.0.1:8765/callback';
        $client = $this->postJson('/monitoring/ai/oauth/register', [
            'client_name'=>'Parity', 'redirect_uris'=>[$redirect], 'token_endpoint_auth_method'=>'none',
        ])->assertCreated()->json('client_id');
        $verifier = bin2hex(random_bytes(32));
        $params = [
            'client_id'=>$client, 'redirect_uri'=>$redirect, 'resource'=>route('monitoring.ai.mcp'),
        ];
        $response = $this->actingAs($owner)->post('/monitoring/ai/oauth/authorize', $params + [
            'response_type'=>'code', 'scope'=>'monitoring:read', 'connection_id'=>$connection,
            'decision'=>'allow', 'code_challenge_method'=>'S256',
            'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $callback);

        $result = $this->postJson('/monitoring/ai/oauth/token', $params + [
            'grant_type'=>'authorization_code', 'code'=>$callback['code'], 'code_verifier'=>$verifier,
        ])->assertOk()->json();
        $refresh = ['client_id'=>$client, 'grant_type'=>'refresh_token', 'refresh_token'=>$result['refresh_token']];

        return $result['access_token'];
    }

    public function test_overlapping_refresh_rejects_loser_without_revoking_winner_but_later_reuse_revokes(): void
    {
        [$owner] = $this->fixture();
        $connection = $this->create($owner);
        $this->parityToken($owner, $connection, $refresh);
        $winner = null;
        $armed = true;
        // Interleave a complete second exchange after the first observed the
        // unused grant, but before its SELECT FOR UPDATE. No timing assumptions.
        DB::listen(function ($query) use (&$armed, &$winner, $refresh) {
            if ($armed && str_contains($query->sql, 'ai_monitoring_grants')
                && str_contains(strtolower($query->sql), 'exists') && str_contains($query->sql, 'used_at')) {
                $armed = false;
                $winner = $this->postJson('/monitoring/ai/oauth/token', $refresh)->assertOk()->json();
            }
        });
        $this->postJson('/monitoring/ai/oauth/token', $refresh)->assertStatus(400)
            ->assertExactJson(['error' => 'invalid_grant']);
        $this->assertNotNull($winner);
        $this->assertDatabaseHas('ai_monitoring_access_logs', ['connection_id'=>$connection, 'operation'=>'refresh_overlap', 'status'=>400]);
        $this->rpc($winner['access_token'], 'tools/list')->assertOk();
        $this->assertSame(1, DB::table('ai_monitoring_grants')->where('connection_id', $connection)
            ->where('kind', 'refresh')->whereNull('used_at')->count());
        $this->postJson('/monitoring/ai/oauth/token', $refresh)->assertStatus(400);
        $this->assertDatabaseHas('ai_monitoring_access_logs', ['connection_id'=>$connection, 'operation'=>'refresh_replay']);
        $this->rpc($winner['access_token'], 'tools/list')->assertUnauthorized();
        $this->assertDatabaseMissing('ai_monitoring_grants', ['connection_id'=>$connection]);
    }

    public function test_events_errors_are_distinct_and_never_log_input(): void
    {
        [$owner] = $this->fixture();
        $connection = $this->create($owner);
        $token = $this->parityToken($owner, $connection);
        $this->travel(1)->minute();
        $before = DB::table('ai_monitoring_connections')->where('id', $connection)->value('last_access_at');
        $this->rpc($token, 'tools/call', ['name'=>'centro_monitoring_events','arguments'=>['cursor'=>123]])
            ->assertOk()->assertJsonPath('error.code', -32602)->assertSee('stringa');
        $this->assertDatabaseHas('ai_monitoring_access_logs', ['connection_id'=>$connection, 'operation'=>'events_cursor_type', 'status'=>422]);
        foreach ([
            [['limit'=>101], 'events_limit', 422, '1 a 100'],
            [['modules'=>'synthetic-private-module'], 'events_modules', 422, 'moduli'],
            [['cursor'=>'synthetic-private-cursor'], 'events_cursor', 410, 'events_cursor'],
        ] as [$args, $reason, $status, $hint]) {
            $response = $this->rpc($token, 'tools/call', ['name'=>'centro_monitoring_events','arguments'=>$args]);
            $response->assertOk()->assertJsonPath('result.isError', true)->assertSee("HTTP $status")->assertSee($hint);
            $this->assertDatabaseHas('ai_monitoring_access_logs', ['connection_id'=>$connection, 'operation'=>$reason, 'status'=>$status]);
        }
        $this->travel(10)->minutes();
        $this->rpc($token, 'tools/list')->assertUnauthorized();
        $this->assertDatabaseHas('ai_monitoring_access_logs', ['connection_id'=>$connection, 'operation'=>'access_expired', 'status'=>401]);
        $this->assertSame($before, DB::table('ai_monitoring_connections')->where('id', $connection)->value('last_access_at'));
        $logs = json_encode(DB::table('ai_monitoring_access_logs')->get());
        foreach ([$token, hash('sha256', $token), 'synthetic-private'] as $private) {
            $this->assertStringNotContainsString($private, $logs);
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['superadmin'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['editor'])]
    public function test_portal_and_mcp_parity_for_scoped_agents(string $role): void
    {
        [$owner, ,$clients,$projects] = $this->fixture();
        DB::table('user_roles')->where('user_id',$owner->id)->update(['role'=>$role]);
        $uuid = fn () => (string) Str::uuid();
        $extra = $uuid();
        DB::table('clients')->insert(['id'=>$extra,'name'=>'Excluded by policy']);
        $project = $uuid();
        DB::table('projects')->insert(['id'=>$project,'client_id'=>$extra,'name'=>'Excluded project']);
        DB::table('project_followers')->insert(['id'=>$uuid(),'project_id'=>$project,'user_id'=>$owner->id]);
        DB::table('clients')->where('id',$clients[0])->update(['name'=>'Livellara','vat_number'=>'IT00000000000']);
        $modules = ['clients','projects','tasks','ongoing','subtasks'];
        if ($role === 'superadmin') {
            $modules[] = 'unlinked_requests';
            $mailbox = $uuid();
            DB::table('gmail_connections')->insert(['id'=>$mailbox,'user_id'=>$owner->id,'email'=>'test@example.test']);
            DB::table('mail_requests')->insert(['id'=>$uuid(),'connection_id'=>$mailbox,'subject'=>'Review','thread_id'=>$uuid(),'suggested_client_id'=>$clients[0]]);
        }
        $broader = $this->create($owner,'Broader agent',$modules);
        $data = $this->data('Restricted agent',$modules);
        $data['clients_all'] = false;
        $data['clients'] = [$clients[0]];
        $this->actingAs($owner)->post('/monitoring/ai/connections',$data)->assertRedirect(route('monitoring.ai.manage'));
        $id = DB::table('ai_monitoring_connections')->where('name','Restricted agent')->value('id');
        $parent = $uuid();
        $child = $uuid();
        $ongoing = $uuid();
        foreach ([$parent,$child,$ongoing] as $task) {
            DB::table('tasks')->insert([
                'id'=>$task,'title'=>'Test '.$task,'client_id'=>$clients[0],
                'task_type'=>$task === $ongoing ? 'ongoing' : 'task',
                'project_id'=>$task === $ongoing ? null : $projects[0],
                'parent_task_id'=>$task === $child ? $parent : null,
                'start_date'=>'2026-12-10','due_date'=>'2027-01-20',
            ]);
            if ($task !== $child) DB::table('task_assignees')->insert(['id'=>$uuid(),'task_id'=>$task,'user_id'=>$owner->id]);
        }
        $this->artisan('monitoring:capture')->assertSuccessful();
        $token = $this->parityToken($owner,$id);
        $cookie = $this->browser($id);
        $base = "/monitoring/ai/agents/$id/data";
        $portal = function ($operation,$args) use ($cookie,$base) {
            $this->flushHeaders();
            $url = $operation === 'item' ? "items/{$args['type']}/{$args['id']}" : $operation.'?'.http_build_query($args);
            return $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$cookie)->getJson("$base/$url");
        };
        $mcp = function ($operation,$args) use ($token) {
            $this->defaultCookies = [];
            return $this->rpc($token,'tools/call',['name'=>'centro_monitoring_'.$operation,'arguments'=>$args])->assertOk();
        };
        $compare = function ($operation,$args) use ($portal,$mcp) {
            $web = $portal($operation,$args)->assertOk()->json();
            $response = $mcp($operation,$args);
            $this->assertEmpty($response->json('result.isError'), $operation.' '.($args['type'] ?? '').' '.($response->json('result.isError') ? $response->json('result.content.0.text') : ''));
            $agent = json_decode($response->json('result.content.0.text'),true,flags:JSON_THROW_ON_ERROR);
            foreach (['data','has_more','schema_version','timezone','sources'] as $field) $this->assertSame($web[$field] ?? null,$agent[$field] ?? null);
            return $web;
        };
        $first = $compare('snapshot',['limit'=>2]);
        $this->assertTrue($first['has_more']);
        $legacy = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($first['next_cursor']),true);
        $access = app(AiMonitoringAccess::class);
        $binding = $access->fingerprint($access->effective($access->connection($id)));
        $legacy['fingerprint'] = hash('sha256',json_encode([$binding,['limit'=>2]]));
        $legacyCursor = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($legacy));
        $mcp('snapshot',['limit'=>2,'cursor'=>$legacyCursor])->assertJsonMissingPath('result.isError')->assertJsonStructure(['result'=>['content']]);
        $mcp('snapshot',['limit'=>3,'cursor'=>$legacyCursor])->assertSee('HTTP 410');
        $page = $first;
        $ids = [];
        do {
            foreach ($page['data'] as $row) {
                $ids[] = $row['entity_id'];
                $compare('item',['type'=>$row['entity_type'],'id'=>$row['entity_id']]);
            }
            $page = $page['has_more'] ? $compare('snapshot',['limit'=>2,'cursor'=>$page['next_cursor']]) : null;
        } while ($page);
        foreach ([$clients[0],$parent,$child,$ongoing] as $visible) $this->assertContains($visible,$ids);
        $this->assertNotContains($extra,$ids);
        $this->assertNotContains($clients[1],$ids);
        $this->assertCount($role === 'superadmin' ? 6 : 5,$ids);
        $this->assertSame('IT00000000000',$compare('item',['type'=>'clients','id'=>$clients[0]])['data'][0]['details']['vat_number']);
        $this->assertCount(1,$compare('snapshot',['q'=>'Livellara'])['data']);
        $projectData = $compare('item',['type'=>'projects','id'=>$projects[0]])['data'][0];
        $links = collect($projectData['details']['related'])->keyBy('modules');
        $linked = $compare('snapshot',$links['tasks'])['data'];
        $this->assertContains($parent,array_column($linked,'entity_id'));
        $this->assertSame(count($linked), $projectData['details']['task_counts']['open']);
        $this->assertFalse($links->has('drive'));
        $this->assertEmpty($compare('snapshot',['modules'=>'tasks','recurring'=>true])['data']);
        if ($role === 'superadmin') {
            $mail = $compare('snapshot',['modules'=>'unlinked_requests']);
            $this->assertSame('not_configured',collect($mail['sources'])->firstWhere('module','gmail_requests')['status']);
        }
        $filters = ['modules'=>'ongoing','person'=>$owner->id,'from'=>'2026-12-01','to'=>'2026-12-31'];
        $this->assertCount(1,$compare('snapshot',$filters+['period'=>'active'])['data']);
        $this->assertCount(0,$compare('snapshot',$filters+['period'=>'due'])['data']);
        $compare('health',[]);
        foreach ([$extra,$clients[1],$uuid()] as $excluded) {
            $args = ['type'=>'clients','id'=>$excluded];
            $portal('item',$args)->assertNotFound();
            $mcp('item',$args)->assertJsonPath('result.isError',true)->assertSee('HTTP 404');
        }
        $portal('snapshot',['modules'=>'drive'])->assertForbidden();
        $mcp('snapshot',['modules'=>'drive'])->assertJsonPath('result.isError',true)->assertSee('HTTP 403');
        DB::table('clients')->whereIn('id',[$extra,$clients[0]])->update(['name'=>'Changed']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $events = $compare('events',['cursor'=>$first['events_cursor']]);
        $this->assertSame([$clients[0]],array_column($events['data'],'entity_id'));
        $this->assertEmpty($compare('events',['cursor'=>$events['next_cursor']])['data']);

        // The second agent can see the excluded client but still cannot exceed the owner's role.
        $this->flushHeaders();
        $this->travel(61)->seconds(); // Start a new rate-limit window for the second OAuth client.
        $otherToken = $this->parityToken($owner,$broader);
        $otherCookie = $this->browser($broader);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$otherCookie);
        $web = $this->getJson("/monitoring/ai/agents/$broader/data/snapshot?modules=clients")->assertOk()->json('data');
        $this->defaultCookies = [];
        $result = $this->rpc($otherToken,'tools/call',['name'=>'centro_monitoring_snapshot','arguments'=>['modules'=>'clients']]);
        $this->assertSame($web,json_decode($result->json('result.content.0.text'),true)['data']);
        $this->assertContains($extra,array_column($web,'entity_id'));
        $this->assertSame($role === 'superadmin', in_array($clients[1],array_column($web,'entity_id'),true));
    }

    private function rpc(string $token, string $method, array $params = [], int $id = 1)
    {
        return $this->withToken($token)->postJson('/monitoring/ai/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);
    }

    public function test_browser_consent_finishes_locally_before_external_navigation(): void
    {
        [$owner] = $this->fixture();
        $connection = $this->create($owner);
        $url = '/monitoring/ai/oauth/authorize';
        $redirect = 'https://callback.invalid/return?demo=1';
        $client = $this->postJson('/monitoring/ai/oauth/register', ['redirect_uris'=>[$redirect]])->assertCreated()->json('client_id');
        $params = ['client_id'=>$client, 'redirect_uri'=>$redirect, 'response_type'=>'code',
            'code_challenge'=>str_repeat('x', 43), 'code_challenge_method'=>'S256', 'state'=>'demo&state'];
        $this->actingAs($owner)->get($url.'?'.http_build_query($params), ['X-Inertia'=>'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', route('monitoring.ai.oauth.authorize', $params));
        $page = $this->get($url.'?'.http_build_query($params))->assertOk();
        $this->assertStringContainsString("form-action 'self'", $page->headers->get('Content-Security-Policy'));
        $headers = ['Sec-Fetch-Mode'=>'navigate'];
        foreach (['allow'=>'code=', 'deny'=>'error=access_denied'] as $decision=>$expected) {
            $response = $this->post($url, $params + ['decision'=>$decision, 'connection_id'=>$connection], $headers)
                ->assertOk()->assertHeaderMissing('Location')->assertHeader('Referrer-Policy','no-referrer')
                ->assertSee($redirect.'&'.$expected)->assertSee('state=demo%26state')->assertSee('window.location.replace');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertMatchesRegularExpression("/script-src 'nonce-[a-f0-9]{32}'/", $response->headers->get('Content-Security-Policy'));
        }
        $params['redirect_uri'] = 'https://unregistered.invalid/';
        $this->post($url, $params + ['decision'=>'deny'], $headers)->assertStatus(400);
    }

    public function test_oauth_pkce_scope_rotation_replay_and_revocation(): void
    {
        [$a,$b,$clients] = $this->fixture();
        $one = $this->create($a, 'OAuth Agent');
        $this->getJson('/.well-known/oauth-protected-resource/monitoring/ai/mcp')->assertOk()->assertJsonPath('resource', route('monitoring.ai.mcp'));
        $this->getJson('/.well-known/oauth-authorization-server/monitoring/ai/oauth')->assertOk()->assertJsonPath('code_challenge_methods_supported.0', 'S256');
        $this->postJson('/monitoring/ai/mcp', ['jsonrpc' => '2.0', 'method' => 'initialize', 'id' => 1])->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $redirect = 'http://127.0.0.1:8765/callback';
        $client = $this->postJson('/monitoring/ai/oauth/register', ['client_name' => 'SDK test', 'redirect_uris' => [$redirect], 'token_endpoint_auth_method' => 'none'])->assertCreated()->json('client_id');
        $verifier = str_repeat('x', 64);
        $params = ['client_id' => $client, 'redirect_uri' => $redirect, 'response_type' => 'code', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'state' => 'synthetic-state', 'scope' => 'monitoring:read monitoring:clients:read', 'resource' => route('monitoring.ai.mcp')];
        $this->actingAs($b)->post('/monitoring/ai/oauth/authorize', $params + ['connection_id' => $one, 'decision' => 'allow'])->assertForbidden();
        $this->actingAs($a)->get('/monitoring/ai/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('OAuth Agent');
        $response = $this->post('/monitoring/ai/oauth/authorize', $params + ['connection_id' => $one, 'decision' => 'allow'])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $callback);
        $this->assertSame('synthetic-state', $callback['state']);
        $exchange = ['client_id' => $client, 'grant_type' => 'authorization_code', 'code' => $callback['code'], 'redirect_uri' => $redirect, 'code_verifier' => $verifier, 'resource' => route('monitoring.ai.mcp')];
        $this->postJson('/monitoring/ai/oauth/token', array_replace($exchange, ['code_verifier' => str_repeat('z', 64)]))->assertStatus(400);
        $token = $this->postJson('/monitoring/ai/oauth/token', $exchange)->assertOk()->assertJsonPath('expires_in', 600)->json();
        $this->postJson('/monitoring/ai/oauth/token', $exchange)->assertStatus(400);
        $this->rpc($token['access_token'], 'initialize', ['protocolVersion' => '2025-11-25'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-11-25');
        $this->rpc($token['access_token'], 'tools/list')->assertOk()->assertJsonCount(4, 'result.tools');
        $snapshot = $this->rpc($token['access_token'], 'tools/call', ['name' => 'centro_monitoring_snapshot', 'arguments' => ['modules' => 'clients']])->assertOk()->json('result.content.0.text');
        $this->assertSame($clients[0], json_decode($snapshot, true)['data'][0]['entity_id']);
        $this->rpc($token['access_token'], 'tools/call', ['name' => 'centro_monitoring_snapshot', 'arguments' => ['modules' => 'projects']])->assertOk()->assertJsonPath('result.isError', true);
        $this->rpc($token['access_token'], 'tools/call', ['name' => 'write_task', 'arguments' => []])->assertOk()->assertJsonPath('error.code', -32602);
        $this->travel(11)->minutes();
        $this->rpc($token['access_token'], 'tools/list')->assertUnauthorized();
        $refresh = ['client_id' => $client, 'grant_type' => 'refresh_token', 'refresh_token' => $token['refresh_token'], 'resource' => route('monitoring.ai.mcp')];
        $this->postJson('/monitoring/ai/oauth/token', $refresh + ['scope' => 'monitoring:read monitoring:projects:read'])->assertStatus(400);
        $new = $this->postJson('/monitoring/ai/oauth/token', $refresh)->assertOk()->json();
        $this->rpc($new['access_token'], 'tools/list')->assertOk();
        $this->postJson('/monitoring/ai/oauth/token', $refresh)->assertStatus(400);
        $this->rpc($new['access_token'], 'tools/list')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertStringNotContainsString($token['access_token'], json_encode(DB::table('ai_monitoring_access_logs')->get()));
    }

    public function test_agent_scope_and_owner_disable_revoke_all_grants(): void
    {
        [$a,$b,$clients] = $this->fixture();
        $one = $this->create($a, 'One');
        $other = $this->create($b, 'Other', withoutExpiry: true);
        $access = app(AiMonitoringAccess::class);
        $oneContext = $access->effective($access->connection($one));
        $otherContext = $access->effective($access->connection($other));
        $oneToken = $access->issue($oneContext, 'access', 10, null, null, ['scopes' => $oneContext->scopes, 'resource' => route('monitoring.ai.mcp')]);
        $otherToken = $access->issue($otherContext, 'access', 10, null, null, ['scopes' => $otherContext->scopes, 'resource' => route('monitoring.ai.mcp')]);
        $this->assertNotNull($access->grantContext($access->grant($oneToken, 'access')));
        DB::table('users')->where('id', $a->id)->update(['account_status' => 'suspended']);
        $this->rpc($oneToken, 'tools/list')->assertUnauthorized();
        $this->rpc($otherToken, 'tools/list')->assertOk();
        DB::table('users')->where('id', $a->id)->update(['account_status' => 'active']);
        $this->rpc($oneToken, 'tools/list')->assertUnauthorized();
        $cookie = $this->browser($other);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $cookie);
        $this->travel(31)->minutes();
        $this->getJson("/monitoring/ai/agents/$other/data/health")->assertUnauthorized();
        $new = $access->issue($otherContext, 'access', 10, null, null, ['scopes' => $otherContext->scopes, 'resource' => route('monitoring.ai.mcp')]);
        $this->actingAs($b)->post("/monitoring/ai/connections/$other/revoke")->assertRedirect(route('monitoring.ai.manage'));
        $this->rpc($new, 'tools/list')->assertUnauthorized();
        $this->assertDatabaseMissing('ai_monitoring_grants', ['connection_id' => $other]);
    }

    public function test_explicit_scope_paginates_without_cross_agent_cursor_reuse(): void
    {
        $a = $this->user('superadmin');
        $ids = [];
        for ($i = 0; $i < 103; $i++) {
            $ids[] = $id = (string) Str::uuid();
            DB::table('clients')->insert(['id' => $id, 'name' => 'Scoped '.$i]);
        }
        $hidden = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $hidden, 'name' => 'OUTSIDE']);
        $data = $this->data('Scoped', ['clients']);
        $data['clients_all'] = false;
        $data['clients'] = $ids;
        $this->actingAs($a)->post('/monitoring/ai/connections', $data)->assertRedirect(route('monitoring.ai.manage'));
        $one = DB::table('ai_monitoring_connections')->where('name', 'Scoped')->value('id');
        $data['name'] = 'Second';
        $this->post('/monitoring/ai/connections', $data)->assertRedirect(route('monitoring.ai.manage'));
        $two = DB::table('ai_monitoring_connections')->where('name', 'Second')->value('id');
        $data['name']='Hidden scope';
        $data['clients']=[$hidden];
        $this->post('/monitoring/ai/connections',$data)->assertRedirect(route('monitoring.ai.manage'));
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_capture_states', 1);
        $this->assertDatabaseCount('monitoring_records', 104);
        $cookie = $this->browser($one);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $cookie);
        $first = $this->getJson("/monitoring/ai/agents/$one/data/snapshot?modules=clients&limit=100")->assertOk()->assertJsonCount(100, 'data')->assertJsonPath('has_more',true)->assertDontSee('OUTSIDE');
        $query = '?modules=clients&limit=100&cursor='.urlencode($first->json('next_cursor'));
        $this->getJson("/monitoring/ai/agents/$one/data/snapshot".$query)->assertOk()->assertJsonCount(3,'data')->assertJsonPath('has_more',false);
        DB::table('clients')->where('id',$hidden)->update(['name'=>'OUTSIDE UPDATED']);
        DB::table('clients')->where('id',$ids[0])->update(['name'=>'Visible update']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $this->getJson("/monitoring/ai/agents/$one/data/events?modules=clients&limit=1&cursor=".urlencode($first->json('events_cursor')))
            ->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.entity_id',$ids[0])->assertJsonPath('has_more',false)->assertDontSee('OUTSIDE');
        $cookie2 = $this->browser($two);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$cookie2);
        $this->getJson("/monitoring/ai/agents/$two/data/snapshot".$query)->assertStatus(410);
    }
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_oauth_family_requires_new_consent_after_thirty_days(bool $withoutExpiry): void
    {
        [$owner] = $this->fixture();
        $data = $this->data('Long duration', ['clients']);
        $data['expiration_mode'] = $withoutExpiry ? 'never' : 'dated';
        $data['expires_at'] = now()->addDays(90)->toDateString();
        config(['monitoring.ai.allow_no_expiration' => $withoutExpiry]);
        $this->actingAs($owner)->post('/monitoring/ai/connections', $data)->assertRedirect(route('monitoring.ai.manage'));
        config(['monitoring.ai.allow_no_expiration' => false]);
        $id = DB::table('ai_monitoring_connections')->where('name', 'Long duration')->value('id');
        $redirect = 'http://127.0.0.1:8765/callback';
        $client = $this->postJson('/monitoring/ai/oauth/register', ['client_name'=>'Lifetime test','redirect_uris'=>[$redirect],'token_endpoint_auth_method'=>'none'])->assertCreated()->json('client_id');
        $verifier = str_repeat('x', 64);
        $params = ['client_id'=>$client,'redirect_uri'=>$redirect,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','scope'=>'monitoring:read','resource'=>route('monitoring.ai.mcp')];
        $response = $this->post('/monitoring/ai/oauth/authorize?remember_agent=1', $params+['connection_id'=>$id,'decision'=>'allow'])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$callback);
        $token = $this->postJson('/monitoring/ai/oauth/token',['client_id'=>$client,'grant_type'=>'authorization_code','code'=>$callback['code'],'redirect_uri'=>$redirect,'code_verifier'=>$verifier,'resource'=>route('monitoring.ai.mcp')])->assertOk()->json();
        $deadline = json_decode(app(AiMonitoringAccess::class)->grant($token['refresh_token'],'refresh')->context,true)['deadline'];
        $this->travelTo(\Carbon\Carbon::createFromTimestamp($deadline-300));
        $refresh = ['client_id'=>$client,'grant_type'=>'refresh_token','refresh_token'=>$token['refresh_token'],'resource'=>route('monitoring.ai.mcp')];
        $new = $this->postJson('/monitoring/ai/oauth/token',$refresh+['remember_agent'=>'1'])->assertOk()->json();
        $this->assertLessThanOrEqual(300,$new['expires_in']);
        $this->assertSame($deadline,json_decode(app(AiMonitoringAccess::class)->grant($new['refresh_token'],'refresh')->context,true)['deadline']);
        $this->travelTo(\Carbon\Carbon::createFromTimestamp($deadline+1));
        $this->rpc($new['access_token'],'tools/list')->assertUnauthorized();
        $this->postJson('/monitoring/ai/oauth/token',array_replace($refresh,['refresh_token'=>$new['refresh_token']]))->assertStatus(400)->assertJsonPath('error','invalid_grant');
    }

    public function test_batched_ai_snapshot_matches_individual_projection(): void
    {
        [$a,$b,$clients,$projects] = $this->fixture();
        $task=(string)Str::uuid(); $dependency=(string)Str::uuid();
        foreach([$task,$dependency] as $id) {
            DB::table('tasks')->insert(['id'=>$id,'client_id'=>$clients[0],'project_id'=>$projects[0],'title'=>'Synthetic task','status'=>'todo']);
            DB::table('task_assignees')->insert(['id'=>(string)Str::uuid(),'task_id'=>$id,'user_id'=>$a->id]);
        }
        DB::table('task_dependencies')->insert(['id'=>(string)Str::uuid(),'task_id'=>$task,'depends_on_task_id'=>$dependency]);
        $agent=$this->create($a,'Batch test',['clients','projects','tasks']);
        $cookie=$this->browser($agent);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$cookie);
        $base="/monitoring/ai/agents/$agent/data";
        $snapshot=$this->getJson($base.'/snapshot?modules=tasks,projects')->assertOk()->assertJsonCount(3,'data')->json('data');
        foreach($snapshot as $row) {
            $item=$this->getJson($base.'/items/'.$row['entity_type'].'/'.$row['entity_id'])->assertOk()->json('data.0');
            $this->assertArrayHasKey('related',$item['details']);
            unset($item['details']['related'], $item['details']['assignees_names'], $item['details']['followers_names']);
            $this->assertSame($item,$row);
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_remembered_oauth_consent_keeps_short_access_and_renews_past_thirty_days(bool $withoutExpiry): void
    {
        [$owner, $other] = $this->fixture();
        $data = $this->data('Remembered agent', ['clients']);
        $data['expiration_mode'] = $withoutExpiry ? 'never' : 'dated';
        $data['expires_at'] = now()->addDays(90)->toDateString();
        config(['monitoring.ai.allow_no_expiration' => $withoutExpiry]);
        $this->actingAs($owner)->post('/monitoring/ai/connections', $data)->assertRedirect(route('monitoring.ai.manage'));
        config(['monitoring.ai.allow_no_expiration' => false]);
        $id = DB::table('ai_monitoring_connections')->where('name', 'Remembered agent')->value('id');
        $connection = app(AiMonitoringAccess::class)->effective(app(AiMonitoringAccess::class)->connection($id));
        $redirect = 'http://127.0.0.1:8765/callback';
        $client = $this->postJson('/monitoring/ai/oauth/register', ['client_name'=>'Remember test','redirect_uris'=>[$redirect],'token_endpoint_auth_method'=>'none'])->assertCreated()->json('client_id');
        $verifier = str_repeat('x', 64);
        $params = ['client_id'=>$client,'redirect_uri'=>$redirect,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','scope'=>'monitoring:read','resource'=>route('monitoring.ai.mcp')];
        $this->get('/monitoring/ai/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('Ricorda agente fino a revoca');
        $this->actingAs($other)->post('/monitoring/ai/oauth/authorize',$params+['connection_id'=>$id,'decision'=>'allow','remember_agent'=>'1'])->assertForbidden();
        $response = $this->actingAs($owner)->post('/monitoring/ai/oauth/authorize',$params+['connection_id'=>$id,'decision'=>'allow','remember_agent'=>'1'])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$callback);
        $token = $this->postJson('/monitoring/ai/oauth/token',['client_id'=>$client,'grant_type'=>'authorization_code','code'=>$callback['code'],'redirect_uri'=>$redirect,'code_verifier'=>$verifier,'resource'=>route('monitoring.ai.mcp')])->assertOk()->assertJsonPath('expires_in',600)->json();
        $grant = app(AiMonitoringAccess::class)->grant($token['refresh_token'],'refresh');
        $context = json_decode($grant->context,true);
        $this->assertTrue($context['remember_agent']);
        $this->assertSame($connection->expires_at?->timestamp,$context['deadline']);
        $this->travel(31)->days();
        $this->rpc($token['access_token'],'tools/list')->assertUnauthorized();
        $refresh = ['client_id'=>$client,'grant_type'=>'refresh_token','refresh_token'=>$token['refresh_token'],'resource'=>route('monitoring.ai.mcp')];
        $new=$this->postJson('/monitoring/ai/oauth/token',$refresh)->assertOk()->assertJsonPath('expires_in',600)->json();
        $this->assertNotSame($token['refresh_token'],$new['refresh_token']);
        $this->rpc($new['access_token'],'tools/list')->assertOk();
        $this->assertSame($context['deadline'],json_decode(app(AiMonitoringAccess::class)->grant($new['refresh_token'],'refresh')->context,true)['deadline']);
        // Every access and renewal still rechecks the original owner's effective rights.
        DB::table('role_permissions')->where('role','editor')->where('permission','clients.view')->update(['allowed'=>false]);
        $this->rpc($new['access_token'],'tools/list')->assertUnauthorized();
        $this->postJson('/monitoring/ai/oauth/token',array_replace($refresh,['refresh_token'=>$new['refresh_token']]))->assertStatus(400)->assertJsonPath('error','invalid_grant');
    }

    public function test_remembered_grant_cannot_outlive_connection_or_revocation(): void
    {
        [$owner] = $this->fixture();
        $id=$this->create($owner,'Remember expiry',['clients']);
        $access=app(AiMonitoringAccess::class);
        $connection=$access->effective($access->connection($id));
        $redirect='http://127.0.0.1:8765/callback';
        $client=$this->postJson('/monitoring/ai/oauth/register',['client_name'=>'Expiry test','redirect_uris'=>[$redirect],'token_endpoint_auth_method'=>'none'])->assertCreated()->json('client_id');
        $verifier=str_repeat('x',64);
        $params=['client_id'=>$client,'redirect_uri'=>$redirect,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','scope'=>'monitoring:read','resource'=>route('monitoring.ai.mcp'),'connection_id'=>$id,'decision'=>'allow','remember_agent'=>'1'];
        $authorize=function()use($params,$client,$redirect,$verifier){
            $response=$this->post('/monitoring/ai/oauth/authorize',$params)->assertRedirect();
            parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$callback);
            return $this->postJson('/monitoring/ai/oauth/token',['client_id'=>$client,'grant_type'=>'authorization_code','code'=>$callback['code'],'redirect_uri'=>$redirect,'code_verifier'=>$verifier,'resource'=>route('monitoring.ai.mcp')])->assertOk()->json();
        };
        $token=$authorize();
        $this->travelTo(\Carbon\Carbon::createFromTimestamp($connection->expires_at->timestamp-300));
        $refresh=['client_id'=>$client,'grant_type'=>'refresh_token','refresh_token'=>$token['refresh_token'],'resource'=>route('monitoring.ai.mcp')];
        $new=$this->postJson('/monitoring/ai/oauth/token',$refresh)->assertOk()->json();
        $this->assertLessThanOrEqual(300,$new['expires_in']);
        $this->travelTo(\Carbon\Carbon::createFromTimestamp($connection->expires_at->timestamp+1));
        $this->rpc($new['access_token'],'tools/list')->assertUnauthorized();
        $this->postJson('/monitoring/ai/oauth/token',array_replace($refresh,['refresh_token'=>$new['refresh_token']]))->assertStatus(400);
        $this->travelBack();
        $token=$authorize();
        $this->actingAs($owner)->post("/monitoring/ai/connections/$id/revoke")->assertRedirect(route('monitoring.ai.manage'));
        $this->rpc($token['access_token'],'tools/list')->assertUnauthorized();
        $this->postJson('/monitoring/ai/oauth/token',array_replace($refresh,['refresh_token'=>$token['refresh_token']]))->assertStatus(400);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_remembered_browser_rotates_short_session_and_replay_revokes_family(bool $withoutExpiry): void
    {
        [$owner, , $clients] = $this->fixture();
        $id=$this->create($owner,'Browser remember',['clients'],$withoutExpiry);
        $otherId=$this->create($owner,'Other agent',['clients']);
        $this->guest();
        $base="/monitoring/ai/agents/$id";
        $remember=\App\Services\MonitoringBrowserRemember::AI_COOKIE;
        $this->get($base)->assertOk()->assertSee('Ricorda agente fino a revoca');
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>'1'])->assertRedirect();
        $cookie=$login->getCookie(AiMonitoringAccess::COOKIE);
        $persistent=$login->getCookie($remember);
        $this->assertNotNull($cookie);$this->assertNotNull($persistent);
        $this->assertTrue($persistent->isSecure());$this->assertTrue($persistent->isHttpOnly());$this->assertSame('strict',$persistent->getSameSite());
        $this->assertSame($base,$persistent->getPath());
        $old=$persistent->getValue();$short=$cookie->getValue();
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE,$short)->withCookie($remember,$old);
        $this->getJson($base.'/data/snapshot')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entity_id', $clients[0]);
        $this->getJson($base.'/data/items/clients/'.$clients[1])->assertNotFound();
        $this->getJson("/monitoring/ai/agents/$otherId/data/snapshot")->assertUnauthorized();
        $this->get('/dashboard')->assertRedirect(route('login'));
        if ($withoutExpiry) {
            $this->travel(45)->days();
        } else {
            $this->travel(11)->minutes();
        }
        $renew=$this->getJson($base.'/data/snapshot')->assertOk();
        $new=$renew->getCookie($remember)->getValue();$newShort=$renew->getCookie(AiMonitoringAccess::COOKIE)->getValue();
        $this->assertNotSame($old,$new);$this->assertNotSame($short,$newShort);
        $this->assertDatabaseMissing('ai_monitoring_grants',['digest'=>hash('sha256',$short)]);
        // Replay of consumed persistent credential with expired short cookie.
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $this->withCookie($remember,$new)->withCookie(AiMonitoringAccess::COOKIE,$newShort);
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
    }

    public function test_remembered_browser_logout_permission_change_and_opt_in(): void
    {
        [$owner]=$this->fixture();
        $id=$this->create($owner,'Browser remembered',['clients'],true);
        $this->guest();
        $base="/monitoring/ai/agents/$id";$remember=\App\Services\MonitoringBrowserRemember::AI_COOKIE;
        $login=$this->post($base.'/login?remember_agent=1',['password'=>self::PASSWORD])->assertRedirect();
        $this->assertDatabaseMissing('ai_monitoring_grants',['connection_id'=>$id,'kind'=>'browser_remember']);
        $this->withCredentials()->withCookie(AiMonitoringAccess::COOKIE, $login->getCookie(AiMonitoringAccess::COOKIE)->getValue());
        $this->travel(31)->minutes();
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>1])->assertRedirect();
        $persistent=$login->getCookie($remember)->getValue();$short=$login->getCookie(AiMonitoringAccess::COOKIE)->getValue();
        $this->withCredentials()->withCookie($remember,$persistent)->withCookie(AiMonitoringAccess::COOKIE,$short);
        $this->post($base.'/logout')->assertRedirect();
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>1])->assertRedirect();
        $this->withCookie($remember,$login->getCookie($remember)->getValue())->withCookie(AiMonitoringAccess::COOKIE,$login->getCookie(AiMonitoringAccess::COOKIE)->getValue());
        DB::table('role_permissions')->where('role','editor')->where('permission','clients.view')->update(['allowed'=>false]);
        $this->getJson($base.'/data/health')->assertUnauthorized();
    }

    public function test_expiration_requires_explicit_choice_and_edit_invalidates_grants(): void
    {
        [$owner] = $this->fixture();
        $id = $this->create($owner, 'Expiry choice', ['clients']);
        $data = $this->data('Expiry choice', ['clients']);
        $this->post("/monitoring/ai/connections/$id", array_replace($data, ['expires_at' => '']))
            ->assertSessionHasErrors('expires_at');
        $access = app(AiMonitoringAccess::class);
        $row = $access->connection($id);
        $this->assertNotNull($row->expires_at);
        $context = $access->effective($row);
        $this->travelTo(\Carbon\Carbon::parse($row->expires_at)->addSecond());
        $this->assertNull($access->effective($row));
        $this->travelBack();
        $oldAccess = $access->issue($context, 'access', 10);
        $oldRefresh = $access->issue($context, 'refresh', 60);
        $oldBrowser = $access->issue($context, 'browser', 10);
        $never = array_replace($data, ['expiration_mode' => 'never', 'expires_at' => '']);

        $this->assertFalse(config('monitoring.ai.allow_no_expiration'));
        $this->get('/monitoring/ai')->assertOk()->assertDontSee('Nessuna scadenza (fino a revoca)');
        $this->post('/monitoring/ai/connections', $never)->assertSessionHasErrors('expiration_mode');
        $this->post("/monitoring/ai/connections/$id", $never)->assertSessionHasErrors('expiration_mode');
        $this->assertDatabaseCount('ai_monitoring_connections', 1);
        $this->assertSame($row->expires_at, $access->connection($id)->expires_at);
        $this->assertNotNull($access->grant($oldAccess, 'access'));

        config(['monitoring.ai.allow_no_expiration' => true]);
        $this->get('/monitoring/ai')->assertOk()->assertSee('Nessuna scadenza (fino a revoca)');
        $existing = $this->create($owner, 'Never during rollout', ['clients'], withoutExpiry: true);
        $this->post("/monitoring/ai/connections/$id", array_replace($data, ['expiration_mode' => 'never', 'expires_at' => '']))
            ->assertRedirect(route('monitoring.ai.manage'));
        $this->assertNull($access->connection($id)->expires_at);
        $this->get('/monitoring/ai')->assertOk()->assertSee('Fino a revoca');
        $this->assertNull($access->grant($oldAccess, 'access'));
        $this->assertNull($access->grant($oldRefresh, 'refresh'));
        $this->assertNull($access->grant($oldBrowser, 'browser'));
        config(['monitoring.ai.allow_no_expiration' => false]);
        $this->post('/monitoring/ai/connections', $never)->assertSessionHasErrors('expiration_mode');
        $this->assertDatabaseCount('ai_monitoring_connections', 2);
        $this->assertNull($access->connection($existing)->expires_at);
        $this->assertNotNull($access->effective($access->connection($existing)));
        $this->get('/monitoring/ai?connection='.$id)->assertOk()->assertDontSee('Nessuna scadenza (fino a revoca)');
        $this->post("/monitoring/ai/connections/$id", $never)->assertRedirect(route('monitoring.ai.manage'));
        $this->assertNull($access->connection($id)->expires_at);
        $newRefresh = $access->issue($access->effective($access->connection($id)), 'refresh', null);
        $this->post("/monitoring/ai/connections/$id", $data + ['expiration_mode' => 'dated'])
            ->assertRedirect(route('monitoring.ai.manage'));
        $this->assertNotNull($access->connection($id)->expires_at);
        $this->assertNull($access->grant($newRefresh, 'refresh'));
    }

}
