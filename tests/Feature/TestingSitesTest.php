<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TestingSiteInventory;
use App\Services\TestingSiteDeletionRunner;
use App\Services\TestingSiteDeletions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingSitesTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_is_superadmin_only_until_explicitly_enabled(): void
    {
        $user = User::factory()->create();
        $roleId = (string) str()->uuid();
        DB::table('user_roles')->insert(['id' => $roleId, 'user_id' => $user->id, 'role' => 'admin']);
        $this->mock(TestingSiteInventory::class)->shouldReceive('scan')->andReturn([]);
        $this->actingAs($user)->get('/tools/testing-sites')->assertForbidden();
        $this->put('/settings/testing-sites', ['managers_enabled' => true])->assertForbidden();
        DB::table('user_roles')->where('id', $roleId)->update(['role' => 'superadmin']);
        $this->get('/tools/testing-sites')->assertOk();
        $this->put('/settings/testing-sites', ['managers_enabled' => true])->assertSessionHasNoErrors();
        DB::table('user_roles')->where('id', $roleId)->update(['role' => 'admin']);
        $this->get('/tools/testing-sites')->assertOk();
        DB::table('user_roles')->where('id', $roleId)->update(['role' => 'editor']);
        $this->get('/tools/testing-sites')->assertForbidden();
    }

    public function test_config_is_parsed_without_executing_php(): void
    {
        $source = <<<'PHP'
<?php
throw new RuntimeException('must not execute');
define('DB_NAME', 'test_db');
define('DB_USER', 'test_user');
define('DB_PASSWORD', 'secret');
define('DB_HOST', 'localhost');
$table_prefix = 'wp_';
PHP;
        $this->assertSame('test_db', (new TestingSiteInventory)->parse($source)['DB_NAME']);
        $this->expectException(\RuntimeException::class);
        (new TestingSiteInventory)->parse(str_replace("'test_db'", "getenv('DATABASE')", $source));
    }

    private function deletionFixture(): array
    {
        $user = User::factory()->create();
        DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $this->actingAs($user);
        $id = (string) str()->uuid();
        $fingerprint = str_repeat('a', 64);
        $site = ['folder' => 'example', 'database' => 'test_db', 'fingerprint' => $fingerprint, 'status' => 'verified'];
        $this->mock(TestingSiteInventory::class)->shouldReceive('scan')->andReturn([$site]);
        $token = ['id' => $id, 'user' => $user->id, 'folder' => 'example', 'database' => 'test_db', 'fingerprint' => $fingerprint, 'expires' => now()->addMinutes(15)->timestamp];
        return [$user, $id, $token, ['confirmation_token' => Crypt::encryptString(json_encode($token)), 'confirmation' => 'example']];
    }

    public function test_reference_check_only_needs_literal_database_name(): void
    {
        $parser = new TestingSiteInventory;
        $source = "<?php throw new RuntimeException('never execute'); define('DB_NAME', 'other.site'); define('DB_PASSWORD', getenv('SECRET')); \$table_prefix = 'prefix-with-dash_';";
        $this->assertSame(['DB_NAME' => 'other.site'], $parser->parseDatabaseReference($source));
        $this->assertSame(['DB_NAME' => 'shared_db'], $parser->parseDatabaseReference("<?php \\define('DB_NAME', 'shared_db');"));
        $unusualPrefix = "<?php define('DB_NAME', 'shared_db'); define('DB_USER', 'user'); define('DB_PASSWORD', 'secret'); define('DB_HOST', 'localhost'); \$table_prefix = 'prefix-with-dash_';";
        $this->assertSame(['DB_NAME' => 'shared_db'], $parser->parseDatabaseReference($unusualPrefix));
        $this->expectException(\RuntimeException::class);
        $parser->parse($unusualPrefix);
    }

    public function test_reference_check_rejects_dynamic_missing_or_duplicate_database_names(): void
    {
        foreach (["define('DB_NAME', getenv('NAME'));", "define('DB_NAME', 'a'.'b');", "define('DB_NAME', 'a'); define('DB_NAME', getenv('NAME'));", "define('DB_NAME', 'a'); define('DB_NAME', 'b');", "define('DB_USER', 'user');"] as $body) {
            try {
                (new TestingSiteInventory)->parseDatabaseReference('<?php '.$body);
                $this->fail('An uncertain database reference must block deletion.');
            } catch (\RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }

    public function test_confirmation_enqueues_once_without_executing_a_deletion_in_http(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        $runner = $this->mock(TestingSiteDeletionRunner::class);
        $runner->shouldReceive('ready')->andReturn(true);
        $runner->shouldNotReceive('delete');
        $this->post('/tools/testing-sites/delete', $payload)->assertSessionHasNoErrors();
        $this->post('/tools/testing-sites/delete', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('testing_site_deletions', 1);
        $this->assertDatabaseHas('testing_site_deletions', ['id' => $id, 'status' => 'pending', 'active_folder' => 'example']);
    }

    public function test_scan_and_delete_limits_are_independent_and_status_keeps_working(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        $runner = $this->mock(TestingSiteDeletionRunner::class);
        $runner->shouldReceive('ready')->andReturn(true);
        $runner->shouldNotReceive('delete');
        for ($i = 0; $i < 6; $i++) {
            $this->get('/tools/testing-sites')->assertOk();
        }
        $this->get('/tools/testing-sites')->assertStatus(429);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/tools/testing-sites/delete', $payload)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post('/tools/testing-sites/delete', $payload)->assertStatus(429);
        $this->get('/tools/testing-sites/status')->assertOk();
        $this->assertDatabaseCount('testing_site_deletions', 1);
    }

    public function test_wrong_confirmation_does_not_queue(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        $this->post('/tools/testing-sites/delete', [...$payload, 'confirmation' => 'wrong'])->assertSessionHasErrors('confirmation');
        $this->assertDatabaseCount('testing_site_deletions', 0);
    }

    public function test_expired_or_other_user_confirmation_is_rejected(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        foreach ([['expires' => now()->subMinute()->timestamp], ['user' => 'someone-else']] as $change) {
            $this->post('/tools/testing-sites/delete', [...$payload, 'confirmation_token' => Crypt::encryptString(json_encode([...$token, ...$change]))])->assertSessionHasErrors('confirmation');
        }
        $this->assertDatabaseCount('testing_site_deletions', 0);
    }

    public function test_worker_rechecks_permissions_before_touching_server(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        $runner = $this->mock(TestingSiteDeletionRunner::class);
        $runner->shouldReceive('ready')->andReturn(true);
        $runner->shouldNotReceive('delete');
        $this->post('/tools/testing-sites/delete', $payload)->assertSessionHasNoErrors();
        DB::table('user_roles')->where('user_id', $user->id)->update(['role' => 'editor']);
        app(TestingSiteDeletions::class)->process();
        $this->assertDatabaseHas('testing_site_deletions', ['id' => $id, 'status' => 'failed', 'active_folder' => null]);
    }

    public function test_worker_executes_once_and_keeps_partial_failure_locked(): void
    {
        [$user, $id, $token, $payload] = $this->deletionFixture();
        $runner = $this->mock(TestingSiteDeletionRunner::class);
        $runner->shouldReceive('ready')->andReturn(true);
        $runner->shouldReceive('delete')->once()->andReturn(['status' => 'partial', 'message' => 'Verifica manuale', 'backup_reference' => $id]);
        $this->post('/tools/testing-sites/delete', $payload)->assertSessionHasNoErrors();
        app(TestingSiteDeletions::class)->process();
        app(TestingSiteDeletions::class)->process();
        $this->assertDatabaseHas('testing_site_deletions', ['id' => $id, 'status' => 'partial', 'active_folder' => 'example', 'backup_reference' => $id]);
    }
}
