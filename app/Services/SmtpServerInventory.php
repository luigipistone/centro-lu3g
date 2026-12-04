<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class SmtpServerInventory
{
    public function inspect(string $domain, string $localPart): array
    {
        $directory = storage_path('app/private/smtp-audit');
        if (!is_file($directory.'/id_ed25519') || !is_file($directory.'/known_hosts')) return ['state' => 'unconfigured'];
        try {
            $process = new Process(['/usr/bin/ssh', '-T', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes', '-o', 'StrictHostKeyChecking=yes',
                '-o', 'ConnectTimeout=5', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts', '-i', $directory.'/id_ed25519', 'centro_smtp_reader@185.169.24.199', 'inventory']);
            $process->setInput(json_encode(['domain' => $domain, 'localPart' => $localPart]));
            $process->setTimeout(20);
            $process->run();
            if (!$process->isSuccessful() || strlen($process->getOutput()) > 8192) throw new \RuntimeException('unavailable');
            $data = json_decode($process->getOutput(), true);
            if (($data['version'] ?? null) !== 1 || ($data['domain'] ?? null) !== $domain || ($data['mailbox'] ?? null) !== $localPart.'@'.$domain) throw new \RuntimeException('invalid response');
            $database = $data['database'] ?? [];
            if (($database['state'] ?? '') === 'checked') {
                foreach (['domainExists', 'mailboxExists'] as $key) if (!is_bool($database[$key] ?? null)) throw new \RuntimeException('invalid state');
                foreach (['domainActive', 'mailboxActive'] as $key) if (!is_bool($database[$key] ?? null) && ($database[$key] ?? null) !== null) throw new \RuntimeException('invalid state');
                $database = array_intersect_key($database, array_flip(['state', 'domainExists', 'mailboxExists', 'domainActive', 'mailboxActive']));
            } else $database = ['state' => 'error'];
            $dkim = ['state' => in_array($data['dkim']['state'] ?? '', ['present', 'missing', 'conflict'], true) ? $data['dkim']['state'] : 'error'];
            if (isset($data['dkim']['selector']) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,62}$/D', $data['dkim']['selector'])) $dkim['selector'] = $data['dkim']['selector'];
            return ['state' => 'connected', 'database' => $database, 'dkim' => $dkim, 'mailbox' => $localPart.'@'.$domain];
        } catch (\Throwable) {
            return ['state' => 'unavailable'];
        }
    }
}
