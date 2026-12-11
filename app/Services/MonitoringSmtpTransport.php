<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Resolves a separate transport without changing Laravel's default mailer. */
class MonitoringSmtpTransport
{
    public function resolve(): ?array
    {
        $from = config('monitoring.email.from');
        $smtp = config('monitoring.email.smtp');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) ||
            !in_array(strtolower(substr(strrchr($from, '@'), 1)), ['lu3g.it', 'lu3g.com'], true)) return null;

        if (config('monitoring.email.source') === 'centro') {
            // Read only an already authorized company mailbox; do not copy its password
            // into the environment, configuration cache, repository or logs.
            $settings = DB::table('email_settings')->first(['smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_email', 'smtp_secure']);
            if (!$settings || !$settings->smtp_enabled || !$settings->smtp_secure ||
                strcasecmp($from, (string) $settings->smtp_from_email) !== 0 ||
                strcasecmp($from, (string) $settings->smtp_username) !== 0 ||
                !in_array((int) $settings->smtp_port, [465, 587], true)) return null;
            $smtp = [...$smtp, 'host' => $settings->smtp_host, 'port' => (int) $settings->smtp_port,
                'scheme' => (int) $settings->smtp_port === 465 ? 'smtps' : 'smtp',
                'username' => $settings->smtp_username, 'password' => $settings->smtp_password];
        } elseif (config('monitoring.email.source') !== 'dedicated') {
            return null;
        }
        if (empty($smtp['host']) || empty($smtp['username']) || empty($smtp['password']) ||
            !in_array($smtp['scheme'] ?? null, ['smtp', 'smtps'], true)) return null;
        return ['from' => $from, 'smtp' => [...$smtp, 'transport' => 'smtp', 'auto_tls' => true, 'require_tls' => true, 'verify_peer' => true]];
    }
}
