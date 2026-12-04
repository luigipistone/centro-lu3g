<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmtpReadHelperTest extends TestCase
{
    public function test_helper_refuses_actions_and_invalid_input_before_accessing_server_files(): void
    {
        foreach (['null', '{"domain":"example.com","action":"create"}', '{"domain":";id"}', str_repeat('x', 2050)] as $input) {
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('scripts/smtp-read-inventory.php')]);
            $process->setInput($input); $process->run();
            $this->assertSame(2, $process->getExitCode());
            $this->assertSame(['error' => 'invalid_request'], json_decode($process->getOutput(), true));
        }
    }

    public function test_config_is_never_executed_and_dynamic_credentials_are_rejected(): void
    {
        require_once base_path('scripts/smtp-read-inventory.php');
        $file = tempnam(sys_get_temp_dir(), 'smtp-read-');
        try {
            file_put_contents($file, <<<'PHP'
<?php
throw new Exception('must not execute');
$CONF['database_host'] = 'localhost';
$CONF['database_name'] = 'postfix';
$CONF['database_user'] = 'fixture';
$CONF['database_password'] = 'fixture-only';
PHP);
            $this->assertSame('fixture', smtpReadConfig([$file])['database_user']);
            file_put_contents($file, "\n\$CONF['database_password'] = getenv('SECRET');", FILE_APPEND);
            $this->expectException(\RuntimeException::class);
            smtpReadConfig([$file]);
        } finally { unlink($file); }
    }

    public function test_dkim_duplicates_missing_and_private_file_metadata(): void
    {
        require_once base_path('scripts/smtp-read-inventory.php');
        $dir = sys_get_temp_dir().'/smtp-'.bin2hex(random_bytes(6));
        mkdir($dir); mkdir($dir.'/keys'); mkdir($dir.'/keys/example.com');
        $private = $dir.'/keys/example.com/key.private';
        try {
            file_put_contents($dir.'/SigningTable', ''); file_put_contents($dir.'/KeyTable', '');
            $this->assertSame('missing', smtpReadDkim('example.com', $dir)['state']);
            file_put_contents($dir.'/SigningTable', "example.com key._domainkey.example.com\n");
            file_put_contents($dir.'/KeyTable', "key._domainkey.example.com example.com:key:$private\n");
            $this->assertSame('conflict', smtpReadDkim('example.com', $dir)['state']);
            file_put_contents($private, 'not a real key - must not be read'); chmod($private, 0000);
            $this->assertSame('present', smtpReadDkim('example.com', $dir)['state']);
            file_put_contents($dir.'/SigningTable', "example.com other\n", FILE_APPEND);
            $this->assertSame('conflict', smtpReadDkim('example.com', $dir)['state']);
        } finally {
            if (file_exists($private)) { chmod($private, 0600); unlink($private); }
            unlink($dir.'/SigningTable'); unlink($dir.'/KeyTable');
            rmdir($dir.'/keys/example.com'); rmdir($dir.'/keys'); rmdir($dir);
        }
    }
}
