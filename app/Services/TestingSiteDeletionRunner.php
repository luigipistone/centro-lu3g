<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class TestingSiteDeletionRunner
{
    private const RUNNER = '/usr/local/sbin/centro-testing-sites';

    public function ready(): bool
    {
        try {
            // Ask the helper directly: PHP open_basedir may forbid inspecting its path.
            $result = $this->call(['status'], 10);
            return ($result['ready'] ?? false) === true && ($result['version'] ?? 0) === 3;
        } catch (\Throwable) {
            return false;
        }
    }

    public function delete(object $request): array
    {
        return $this->call(['clear-site-no-backup', $request->folder, $request->database_name, $request->fingerprint, $request->id], 3600);
    }

    public function result(string $id): array
    {
        return $this->call(['result', $id], 10);
    }

    private function call(array $arguments, int $timeout): array
    {
        $process = new Process(['/usr/bin/sudo', '-n', self::RUNNER, ...$arguments]);
        $process->setTimeout($timeout);
        $process->run();
        $result = json_decode($process->getOutput(), true);
        if (! is_array($result)) throw new \RuntimeException('Risposta del servizio non disponibile.');
        return $result;
    }
}
