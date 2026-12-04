<?php
namespace Tests\Unit;
use App\Services\SmtpDnsChecklist;
use PHPUnit\Framework\TestCase;

class SmtpDnsChecklistTest extends TestCase
{
    private function check(array $spf, array $dkim = [], array $dmarc = [], ?array $expected = null): array
    {
        $record = fn ($values) => ['state' => $values ? 'present' : 'missing', 'values' => $values];
        return (new SmtpDnsChecklist)->build('example.com', 'key', ['TXT' => $record($spf), 'DKIM' => $record($dkim), 'DMARC' => $record($dmarc)], $expected);
    }
    public function test_spf_proposal_preserves_existing_senders(): void
    {
        $checks = $this->check(['v=spf1 a include:example.org ~all']);
        $this->assertSame('v=spf1 include:_spf.lu3g.com a include:example.org ~all', $checks[0]['proposal']);
        $this->assertSame(['v=spf1 a include:example.org ~all'], $checks[0]['current']);
        $this->assertNull($this->check(['v=spf1 redirect=example.org'])[0]['proposal']);
        $this->assertSame('conflict', $this->check(['v=spf1 -all', 'v=spf1 ~all'])[0]['state']);
        $this->assertNotSame('present', $this->check(['v=spf1 -all include:_spf.lu3g.com'])[0]['state']);
    }
    public function test_dkim_comparison_and_dmarc_policy(): void
    {
        $expected = ['name' => 'key._domainkey', 'value' => 'v=DKIM1; k=rsa; p=TEST'];
        $checks = $this->check(['v=spf1 include:_spf.lu3g.com ~all'], ['v=DKIM1;k=rsa;p=TEST;'], ['v=DMARC1; p=none;'], $expected);
        $this->assertSame('match', $checks[1]['state']);
        $this->assertSame('present', $checks[2]['state']);
        $this->assertSame('mismatch', $this->check([], ['v=DKIM1;p=OTHER'], [], $expected)[1]['state']);
        $this->assertSame('review', $this->check([], [], ['v=DMARC1; p=none; p=reject;'])[2]['state']);
        $this->assertSame('missing', $this->check([])[1]['state']);
    }
    public function test_dns_error_does_not_propose_replacement(): void
    {
        $error = ['state' => 'error', 'values' => []];
        $checks = (new SmtpDnsChecklist)->build('example.com', 'key', ['TXT' => $error, 'DKIM' => $error, 'DMARC' => $error], null);
        foreach ($checks as $check) { $this->assertSame('error', $check['state']); $this->assertNull($check['proposal']); }
    }
}
