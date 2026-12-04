<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SmtpAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmtpAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(\App\Services\SmtpServerInventory::class)->shouldReceive('inspect')->andReturn(['state' => 'unconfigured'])->byDefault();
    }

    public function test_server_inventory_is_reported_and_selector_is_discovered(): void
    {
        $this->mock(\App\Services\SmtpServerInventory::class)->shouldReceive('inspect')->with('example.com', 'smtp')->once()->andReturn([
            'state' => 'connected', 'database' => ['state' => 'checked', 'domainExists' => true, 'domainActive' => true, 'mailboxExists' => true, 'mailboxActive' => false],
            'dkim' => ['state' => 'present', 'selector' => 'existing'],
        ]);
        Http::fake(['dns.google/*' => Http::response(['Status' => 0])]);
        $result = app(SmtpAnalysis::class)->analyze('example.com', null);
        $this->assertSame('existing', $result['selector']);
        $this->assertSame('Presente, disattivato', $result['plan'][4]['state']);
        Http::assertSent(fn ($r) => $r['name'] === 'existing._domainkey.example.com');
    }

    public function test_only_superadmin_can_access_or_analyze(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['admin', 'editor'] as $role) {
            DB::table('user_roles')->where('user_id', $user->id)->delete();
            DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'role' => $role]);
            $this->get('/tools/smtp-analysis')->assertForbidden();
            $this->postJson('/tools/smtp-analysis', ['domain' => 'example.com'])->assertForbidden();
        }
        Http::assertNothingSent();
        DB::table('user_roles')->where('user_id', $user->id)->update(['role' => 'superadmin']);
        $this->get('/tools/smtp-analysis')->assertOk();
        $response = $this->postJson('/tools/smtp-analysis', ['domain' => 'http://127.0.0.1']);
        $this->assertSame(422, $response->status(), $response->getContent());
        Http::assertNothingSent();
    }

    public function test_superadmin_can_analyze_and_txt_chunks_are_joined(): void
    {
        $user = User::factory()->create();
        DB::table('user_roles')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'role' => 'superadmin']);
        Http::fake(['dns.google/*' => Http::response(['Status' => 0, 'Answer' => [
            ['type' => 16, 'data' => '"v=spf1 " "include:_spf.lu3g.com -all"'],
        ]])]);
        $this->actingAs($user)->postJson('/tools/smtp-analysis', ['domain' => 'EXAMPLE.COM', 'selector' => 'key'])
            ->assertOk()->assertJsonPath('domain', 'example.com')->assertJsonPath('plan.0.state', 'Presente')
            ->assertJsonPath('records.TXT.values.0', 'v=spf1 include:_spf.lu3g.com -all');
        Http::assertSentCount(7);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('dns.google', parse_url($request->url(), PHP_URL_HOST));
            $this->assertSame('GET', $request->method());
        }
    }

    public function test_missing_dns_and_errors_are_distinct_and_server_is_never_contacted(): void
    {
        $status = 3;
        Http::fake(fn () => Http::response(['Status' => $status]));
        $result = app(SmtpAnalysis::class)->analyze('example.com', null);
        $this->assertSame('missing', $result['records']['DMARC']['state']);
        $this->assertSame('Proposta', $result['plan'][1]['state']);
        $this->assertSame('unknown', $result['records']['DKIM']['state']);
        Http::assertSentCount(6);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://dns.google/resolve?'));
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['dns.google/*' => Http::response(['Status' => 2])]);
        $result = app(SmtpAnalysis::class)->analyze('example.com', 'selector');
        $this->assertSame('error', $result['records']['DMARC']['state']);
        $this->assertNull($result['plan'][1]['proposal']);
    }

    public function test_duplicate_spf_is_not_merged(): void
    {
        Http::fake(['dns.google/*' => Http::response(['Status' => 0, 'Answer' => [
            ['type' => 16, 'data' => 'v=spf1 -all'], ['type' => 16, 'data' => 'v=spf1 ~all'],
        ]])]);
        $result = app(SmtpAnalysis::class)->analyze('example.com', null);
        $this->assertSame('Conflitto', $result['plan'][0]['state']);
        $this->assertNull($result['plan'][0]['proposal']);
    }
}
