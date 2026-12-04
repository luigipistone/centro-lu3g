<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\SmtpProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmtpProvisionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $this->actingAs($user);
        return $user;
    }

    private function plan(array $actions = ['domain', 'mailbox', 'dkim']): array
    {
        $this->mock(SmtpProvisioner::class)->shouldReceive('call')->once()->with(['action' => 'plan', 'domain' => 'example.com', 'localPart' => 'smtp'])
            ->andReturn(['status' => 'ready', 'actions' => $actions, 'fingerprint' => str_repeat('a', 64)]);
        return $this->postJson('/tools/smtp-provision/plan', ['domain' => 'EXAMPLE.COM', 'localPart' => 'smtp'])->assertOk()->json();
    }

    public function test_permissions_and_invalid_confirmation(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/tools/smtp-provision/plan')->assertForbidden();
        $this->postJson('/tools/smtp-provision')->assertForbidden();
        $this->getJson('/tools/smtp-provision')->assertForbidden();
        $this->admin();
        $this->postJson('/tools/smtp-provision', ['token' => 'invalid'])->assertStatus(422);
        $this->assertDatabaseCount('smtp_provision_operations', 0);
    }

    public function test_confirmation_idempotency_and_encrypted_password(): void
    {
        $this->admin(); $plan = $this->plan();
        $payload = json_decode(Crypt::decryptString($plan['token']), true);
        $this->mock(SmtpProvisioner::class)->shouldReceive('call')->once()->withArgs(function ($r) use ($payload) {
            return $r['action'] === 'create' && $r['id'] === $payload['id'] && strlen($r['password']) === 24;
        })->andReturn(['id' => $payload['id'], 'status' => 'complete', 'created' => ['domain', 'mailbox', 'dkim'], 'phase' => 'complete']);
        $input = ['token' => $plan['token'], 'confirmation' => 'example.com', 'acknowledged' => true];
        $this->postJson('/tools/smtp-provision', $input)->assertOk()->assertJsonPath('status', 'complete')->assertJsonMissingPath('password');
        $this->postJson('/tools/smtp-provision', $input)->assertOk();
        $this->assertDatabaseCount('smtp_provision_operations', 1);
        $password = $this->postJson('/tools/smtp-provision/'.$payload['id'].'/password')->assertOk()->json('password');
        $this->assertNotSame($password, DB::table('smtp_provision_operations')->value('password_encrypted'));
        $this->assertSame(24, strlen($password));
        $this->admin();
        $this->postJson('/tools/smtp-provision/'.$payload['id'].'/password')->assertNotFound();
    }

    public function test_expired_other_user_and_empty_plan_do_not_create(): void
    {
        $this->admin(); $plan = $this->plan([]);
        $input = ['token' => $plan['token'], 'confirmation' => 'example.com', 'acknowledged' => true];
        $this->postJson('/tools/smtp-provision', $input)->assertStatus(422);
        $payload = json_decode(Crypt::decryptString($plan['token']), true);
        $payload['actions'] = ['mailbox']; $payload['expires'] = time() - 1;
        $input['token'] = Crypt::encryptString(json_encode($payload));
        $this->postJson('/tools/smtp-provision', $input)->assertStatus(422)->assertJsonPath('code', 'plan_expired');
        $payload['expires'] = time() + 300; $payload['user'] = 'another';
        $input['token'] = Crypt::encryptString(json_encode($payload));
        $this->postJson('/tools/smtp-provision', $input)->assertStatus(422);
        $this->assertDatabaseCount('smtp_provision_operations', 0);
    }

    public function test_interruption_preserves_operation_and_never_resends(): void
    {
        $this->admin(); $plan = $this->plan(['dkim']);
        $this->mock(SmtpProvisioner::class)->shouldReceive('call')->once()->andThrow(new \RuntimeException());
        $input = ['token' => $plan['token'], 'confirmation' => 'example.com', 'acknowledged' => true];
        $id = $this->postJson('/tools/smtp-provision', $input)->assertOk()->assertJsonPath('status', 'unknown')->json('id');
        $this->postJson('/tools/smtp-provision', $input)->assertOk();
        $this->postJson('/tools/smtp-provision/'.$id.'/password')->assertStatus(409);
    }
}
