<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class SmtpProvisioner
{
    public function call(array $request): array
    {
        $directory = storage_path('app/private/smtp-provision');
        if (!is_file($directory.'/id_ed25519') || !is_file($directory.'/known_hosts')) {
            throw new \RuntimeException('Accesso di creazione non ancora installato.');
        }
        $process = new Process(['/usr/bin/ssh', '-T', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes', '-o', 'StrictHostKeyChecking=yes',
            '-o', 'ConnectTimeout=5', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts', '-i', $directory.'/id_ed25519', 'centro_smtp_creator@185.169.24.199', 'provision']);
        $process->setInput(json_encode($request));
        $process->setTimeout(90);
        try {
            $process->run();
            $result = json_decode($process->getOutput(), true);
            if (!$process->isSuccessful() || strlen($process->getOutput()) > 16384 || !is_array($result)) throw new \RuntimeException();
            return $result;
        } catch (\Throwable) {
            throw new \RuntimeException('Collegamento non disponibile o piano cambiato. Verificare lo stato prima di riprovare.');
        }
    }
}
