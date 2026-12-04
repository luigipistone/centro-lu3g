<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\SmtpServerInventory;
use App\Services\SmtpTestSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmtpTestSendTest extends TestCase
{
    use RefreshDatabase;
    private function setupOperation(array $created = ['mailbox']): string
    {
        $user = User::factory()->create(); $this->actingAs($user);
        DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        $id = (string) str()->uuid();
        DB::table('smtp_provision_operations')->insert(['id' => $id, 'user_id' => $user->id, 'domain' => 'example.com', 'local_part' => 'smtp',
            'password_encrypted' => Crypt::encryptString('test-secret'), 'status' => 'complete', 'result' => json_encode(['created' => $created]), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }
    private function inventory(bool $present = true): void
    {
        $this->mock(SmtpServerInventory::class)->shouldReceive('inspect')->with('example.com', 'smtp')->andReturn(['database' => ['state' => 'checked',
            'domainExists' => $present, 'domainActive' => $present, 'mailboxExists' => $present, 'mailboxActive' => $present], 'dkim' => ['state' => $present ? 'present' : 'missing']]);
    }
    public function test_confirmed_send_is_once_and_accepted_not_delivered(): void
    {
        $id = $this->setupOperation(); $this->inventory();
        $this->mock(SmtpTestSender::class)->shouldReceive('send')->once()->with('smtp@example.com', 'test-secret', 'recipient@example.org')->andReturn('queue-id');
        $input = ['recipient' => 'recipient@example.org', 'confirmed' => true, 'attemptId' => (string) str()->uuid()];
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input)->assertOk()->assertJsonPath('attempt.status', 'accepted')->assertDontSee('test-secret');
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input)->assertOk()->assertJsonPath('attempt.message_id', 'queue-id');
        $this->getJson('/tools/smtp-provision/'.$id.'/tests')->assertOk()->assertJsonCount(1, 'attempts');
        $this->assertDatabaseCount('smtp_test_attempts', 1);
    }
    public function test_no_send_without_confirmation_or_for_removed_resources(): void
    {
        $id = $this->setupOperation(); $this->inventory(false);
        $this->mock(SmtpTestSender::class)->shouldNotReceive('send');
        $input = ['recipient' => 'recipient@example.org', 'attemptId' => (string) str()->uuid()];
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input)->assertStatus(422);
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input + ['confirmed' => true])->assertStatus(409);
        $this->assertDatabaseCount('smtp_test_attempts', 0);
    }
    public function test_failure_is_sanitized_and_not_retried(): void
    {
        $id = $this->setupOperation(); $this->inventory();
        $this->mock(SmtpTestSender::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('SECRET credentials', 451));
        $input = ['recipient' => 'recipient@example.org', 'confirmed' => true, 'attemptId' => (string) str()->uuid()];
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input)->assertOk()->assertJsonPath('attempt.status', 'unknown')->assertJsonPath('attempt.smtp_code', 451)->assertDontSee('SECRET');
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', $input)->assertOk();
    }
    public function test_only_owner_superadmin_can_access_and_preexisting_mailbox_has_no_credential(): void
    {
        $id = $this->setupOperation(['domain', 'dkim']);
        $this->mock(SmtpTestSender::class)->shouldNotReceive('send');
        $this->postJson('/tools/smtp-provision/'.$id.'/tests', ['recipient' => 'a@example.org', 'confirmed' => true, 'attemptId' => (string) str()->uuid()])->assertStatus(409);
        $other = User::factory()->create(); $this->actingAs($other);
        $this->getJson('/tools/smtp-provision/'.$id.'/tests')->assertForbidden();
        $this->postJson('/tools/smtp-provision/'.$id.'/tests')->assertForbidden();
        DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $other->id, 'role' => 'superadmin']);
        $this->getJson('/tools/smtp-provision/'.$id.'/tests')->assertNotFound();
    }
}
