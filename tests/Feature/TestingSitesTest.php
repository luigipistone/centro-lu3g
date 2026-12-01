<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TestingSiteInventory;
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
}
