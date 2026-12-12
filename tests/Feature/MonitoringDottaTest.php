<?php

namespace Tests\Feature;

use App\Models\ApiConnection;
use App\Models\User;
use App\Services\MonitoringAccess;
use App\Services\MonitoringDottaAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringDottaTest extends TestCase
{
    use RefreshDatabase;

    private string $credentialPath;
    private const PASSWORD = 'Dotta private synthetic password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->credentialPath = sys_get_temp_dir().'/dotta-test-'.Str::uuid().'/credential.json';
        $this->app->instance(MonitoringDottaAccess::class, new class($this->credentialPath) extends MonitoringDottaAccess {
            public function __construct(private string $file) {}
            protected function path(): string { return $this->file; }
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->credentialPath)) {
            if (is_file($this->credentialPath)) unlink($this->credentialPath);
            if (is_dir(dirname($this->credentialPath))) rmdir(dirname($this->credentialPath));
        }
        parent::tearDown();
    }

    private function fixture(): array
    {
        $owner = User::factory()->create(['email' => MonitoringAccess::EMAIL, 'password' => Hash::make('Centro synthetic password')]);
        DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $owner->id, 'role' => 'superadmin']);
        $ids = [];
        for ($i = 0; $i < 103; $i++) {
            $ids[] = $id = (string) Str::uuid();
            DB::table('clients')->insert(['id' => $id, 'name' => 'Client '.$i, 'notes' => 'PRIVATE_NOTE']);
        }
        $hidden = (string) Str::uuid();
        DB::table('clients')->insert(['id' => $hidden, 'name' => 'HIDDEN_CLIENT']);
        $c = ApiConnection::create(['name' => 'Dotta definitive', 'kind' => 'general', 'created_by' => $owner->id, 'expires_at' => now()->addDays(2), 'scopes' => ['monitoring:read', 'monitoring:clients:read'], 'access_policy' => ['clients' => ['ids' => $ids]]]);
        config(['monitoring.dotta.connection_id' => $c->id]);
        app(MonitoringDottaAccess::class)->configure($c, self::PASSWORD);
        return [$owner, $c, $ids, $hidden];
    }

    private function portalLogin(): string
    {
        $response = $this->post('/monitoring/dotta/login', ['password' => self::PASSWORD]);
        $response->assertRedirect(route('monitoring.dotta.index'));
        $cookie = $response->getCookie(MonitoringDottaAccess::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/monitoring/dotta', $cookie->getPath());
        $this->assertGuest();
        return $cookie->getValue();
    }

    public function test_legacy_unlinked_requests_are_opt_in_and_mailbox_scoped(): void
    {
        [$owner,$connection,$clients,$hidden] = $this->fixture();
        $connection->update([
            'scopes'=>['monitoring:read','monitoring:unlinked_requests:read'],
            'access_policy'=>['clients'=>['ids'=>$clients],'projects'=>['all'=>true],'users'=>['ids'=>[$owner->id]]],
        ]);
        $mailbox = (string) Str::uuid();
        DB::table('gmail_connections')->insert(['id'=>$mailbox,'user_id'=>$owner->id,'email'=>'synthetic@example.test']);
        foreach ([$clients[0],$hidden] as $client) {
            DB::table('mail_requests')->insert(['id'=>$client,'connection_id'=>$mailbox,'subject'=>'Richiesta',
                'thread_id'=>$client,'suggested_client_id'=>$client]);
        }
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE,$this->portalLogin());
        $base = '/monitoring/dotta/data';
        $this->getJson("$base/snapshot?modules=unlinked_requests")->assertOk()
            ->assertJsonCount(1,'data')->assertJsonPath('data.0.entity_id',$clients[0]);
        $this->getJson("$base/items/unlinked_requests/$hidden")->assertNotFound();
        $this->getJson("$base/snapshot?modules=drive")->assertForbidden();
    }

    public function test_private_portal_authentication_isolation_pagination_and_incremental_events(): void
    {
        [$owner, $c, $ids, $hidden] = $this->fixture();
        $base = '/monitoring/dotta';
        $this->get($base)->assertOk()->assertSee('Accesso privato')->assertDontSee('Monitoring Dotta</h1>', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $this->post($base.'/login', ['password'=>'bad'])->assertUnauthorized();
        $cookie = $this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE, $cookie);
        $this->get($base)->assertOk()->assertSee('Monitoraggio operativo riservato')->assertSee('Ricerca')->assertDontSee(self::PASSWORD);
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->getJson('/api/v1/monitoring/snapshot')->assertUnauthorized();
        $this->getJson('/api/v1/clients')->assertUnauthorized();
        $this->postJson($base.'/data/snapshot')->assertStatus(405);
        $this->get($base.'/setup')->assertRedirect(route('login'));
        $first = $this->getJson($base.'/data/snapshot?modules=clients&limit=100')->assertOk()->assertJsonCount(100, 'data')->assertJsonPath('has_more', true)->assertHeader('Cache-Control', 'max-age=0, no-store, private')->assertDontSee('PRIVATE_NOTE')->assertDontSee('HIDDEN_CLIENT');
        $second = $this->getJson($base.'/data/snapshot?modules=clients&limit=100&cursor='.urlencode($first->json('next_cursor')))->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('has_more', false);
        $this->assertEqualsCanonicalizing($ids, array_merge(array_column($first->json('data'),'entity_id'), array_column($second->json('data'),'entity_id')));
        $this->getJson($base.'/data/snapshot?modules=tasks')->assertForbidden();
        $this->getJson($base.'/data/items/clients/'.$hidden)->assertNotFound();
        $this->getJson($base.'/data/items/clients/'.$ids[0])->assertOk()->assertJsonPath('data.0.entity_id',$ids[0]);
        $this->getJson($base.'/data/health')->assertOk();
        $this->artisan('monitoring:capture')->assertSuccessful();
        $baseline = $this->getJson($base.'/data/snapshot?modules=clients')->assertOk()->json('events_cursor');
        DB::table('clients')->whereIn('id', array_slice($ids,0,3))->update(['name'=>'Updated']);
        $this->artisan('monitoring:capture')->assertSuccessful();
        $events = $this->getJson($base.'/data/events?modules=clients&limit=2&cursor='.urlencode($baseline))->assertOk()->assertJsonCount(2,'data')->assertJsonPath('has_more',true);
        $end = $this->getJson($base.'/data/events?modules=clients&limit=2&cursor='.urlencode($events->json('next_cursor')))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('has_more',false);
        $this->getJson($base.'/data/events?modules=clients&limit=2&cursor='.urlencode($end->json('next_cursor')))->assertOk()->assertJsonCount(0,'data');
        $this->post($base.'/logout')->assertRedirect(route('monitoring.dotta.index'));
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens',0);
    }

    public function test_expiry_revocation_and_owner_only_configuration(): void
    {
        [$owner, $c] = $this->fixture();
        $base='/monitoring/dotta';
        $cookie=$this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE,$cookie);
        $this->travel(31)->minutes();
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $cookie=$this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE,$cookie);
        $c->update(['revoked_at'=>now()]);
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $this->post($base.'/login',['password'=>self::PASSWORD])->assertUnauthorized();
        $c->update(['revoked_at'=>null]);
        $other=User::factory()->create();
        DB::table('user_roles')->insert(['id'=>(string)Str::uuid(),'user_id'=>$other->id,'role'=>'superadmin']);
        $this->actingAs($other)->get($base.'/setup')->assertForbidden();
        $this->actingAs($owner)->get($base.'/setup')->assertOk()->assertSee('Accesso configurato');
        $this->post($base.'/setup',['action'=>'configure','current_password'=>'wrong','password'=>self::PASSWORD,'password_confirmation'=>self::PASSWORD])->assertForbidden();
        $this->post($base.'/setup',['action'=>'configure','current_password'=>'Centro synthetic password','password'=>'a new private synthetic password','password_confirmation'=>'a new private synthetic password'])->assertOk()->assertSee('sessioni precedenti');
        $this->assertStringNotContainsString('a new private synthetic password', file_get_contents($this->credentialPath));
        $this->assertDatabaseCount('personal_access_tokens',0);
    }
    public function test_absolute_expiry_connection_expiry_and_scope_changes_invalidate_session(): void
    {
        [$owner, $c] = $this->fixture();
        $base = '/monitoring/dotta';
        $cookie = $this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE, $cookie);
        for ($i = 0; $i < 19; $i++) {
            $this->travel(25)->minutes();
            $this->getJson($base.'/data/health')->assertOk();
        }
        $this->travel(5)->minutes();
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $cookie = $this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE, $cookie);
        $c->update(['scopes' => ['monitoring:read']]);
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $c->update(['scopes' => ['monitoring:read', 'monitoring:clients:read']]);
        $cookie = $this->portalLogin();
        $this->withCredentials()->withCookie(MonitoringDottaAccess::COOKIE, $cookie);
        $c->update(['expires_at' => now()->subMinute()]);
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $this->post($base.'/login', ['password' => self::PASSWORD])->assertUnauthorized();
    }

    public function test_remembered_dotta_browser_renews_and_revokes_without_ordinary_login(): void
    {
        [$owner,$c]=$this->fixture();
        $base='/monitoring/dotta';$remember=\App\Services\MonitoringBrowserRemember::DOTTA_COOKIE;
        $this->get($base)->assertOk()->assertSee('Ricorda agente fino a revoca');
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>'1'])->assertRedirect();
        $persistent=$login->getCookie($remember);$short=$login->getCookie(MonitoringDottaAccess::COOKIE);
        $this->assertNotNull($persistent);$this->assertNotNull($short);
        $this->assertTrue($persistent->isSecure());$this->assertTrue($persistent->isHttpOnly());$this->assertSame('strict',$persistent->getSameSite());
        $this->assertSame($base,$persistent->getPath());
        $old=$persistent->getValue();$oldShort=$short->getValue();
        $this->withCredentials()->withCookie($remember,$old)->withCookie(MonitoringDottaAccess::COOKIE,$oldShort);
        $this->getJson($base.'/data/snapshot')->assertOk();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->travel(11)->minutes();
        $this->withCookie(MonitoringDottaAccess::COOKIE,''); // Reopened browser, only persistent credential.
        $renew=$this->getJson($base.'/data/snapshot')->assertOk();
        $new=$renew->getCookie($remember)->getValue();$newShort=$renew->getCookie(MonitoringDottaAccess::COOKIE)->getValue();
        $this->assertNotSame($old,$new);$this->assertNotSame($oldShort,$newShort);
        $this->withCookie($remember,$new)->withCookie(MonitoringDottaAccess::COOKIE,$newShort);
        $this->getJson($base.'/data/health')->assertOk();
        $this->post($base.'/logout')->assertRedirect();
        $this->getJson($base.'/data/health')->assertUnauthorized();
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>1])->assertRedirect();
        $this->withCookie($remember,$login->getCookie($remember)->getValue())->withCookie(MonitoringDottaAccess::COOKIE,$login->getCookie(MonitoringDottaAccess::COOKIE)->getValue());
        // Password rotation revokes both remembered and short Dotta grants.
        app(MonitoringDottaAccess::class)->configure($c,'Another synthetic Dotta password');
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $this->assertDatabaseMissing('ai_monitoring_grants',['connection_id'=>$c->id,'kind'=>'dotta_remember']);
    }

    public function test_remembered_dotta_connection_revocation_invalidates_both_cookies(): void
    {
        [$owner,$c]=$this->fixture();
        $base='/monitoring/dotta';$remember=\App\Services\MonitoringBrowserRemember::DOTTA_COOKIE;
        $login=$this->post($base.'/login',['password'=>self::PASSWORD,'remember_agent'=>'1'])->assertRedirect();
        $this->withCredentials()->withCookie($remember,$login->getCookie($remember)->getValue())->withCookie(MonitoringDottaAccess::COOKIE,$login->getCookie(MonitoringDottaAccess::COOKIE)->getValue());
        $c->update(['revoked_at'=>now()]);
        $this->getJson($base.'/data/snapshot')->assertUnauthorized();
        $this->get($base)->assertOk()->assertSee('Accesso privato');
    }

}
