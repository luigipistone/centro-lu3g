<?php

use App\Services\CentroBackupService;
use App\Services\AirmailStorage;
use App\Services\CentroNotificationService;
use App\Services\EmployeeDossierExpiryService;
use App\Services\ScheduledCompanyMessageService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command;

Schedule::command('centro:google-calendar-sync')->everyMinute()->withoutOverlapping(30)->runInBackground();
Schedule::command('centro:teamleader-sync')->everyMinute()->withoutOverlapping(30)->runInBackground();
Schedule::command('centro:gmail-requests-sync')->everyMinute()->withoutOverlapping(30)->runInBackground();

Artisan::command('centro:delete-testing-sites', function (\App\Services\TestingSiteDeletions $service) {
    $service->process();
})->purpose('Process only manually confirmed testing-site deletions');
Schedule::command('centro:delete-testing-sites')->everyMinute()->withoutOverlapping(65)->runInBackground();

Artisan::command('centro:integration-webhooks', function (\App\Services\IntegrationWebhooks $service) {
    $service->capture();
    $service->deliver();
    app(\App\Services\CommonApiWebhooks::class)->capture();
    app(\App\Services\CommonApiWebhooks::class)->deliver();
    DB::table('api_events')->whereIn('status', ['delivered', 'cancelled'])->where('updated_at', '<', now()->subDays(30))->delete();
    DB::table('api_request_logs')->where('created_at', '<', now()->subDays(30))->delete();
    DB::table('api_webhook_deliveries')->whereIn('status', ['delivered', 'cancelled'])->where('updated_at', '<', now()->subDays(30))->delete();
})->purpose('Rileva aggiornamenti delle integrazioni e invia webhook in attesa');
Schedule::command('centro:integration-webhooks')->everyMinute()->withoutOverlapping(10);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('centro:publish-messages', function (ScheduledCompanyMessageService $service) {
    $this->info($service->publishDue().' messaggi pubblicati.');
})->purpose('Publish scheduled company messages');

Schedule::command('centro:publish-messages')->everyMinute()->withoutOverlapping();

Artisan::command('report:sync', function (\App\Services\ReportAutomaticSync $sync, \App\Services\ReportSettings $settings) {
    if (! $settings->configured()) return;
    $actor = DB::table('user_roles')->where('role', 'superadmin')->orderBy('user_id')->value('user_id');
    if (! $actor) return;
    try {
        $result = $sync->execute($actor);
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE));
        return $result['errors'] ? Command::FAILURE : Command::SUCCESS;
    } catch (\Throwable $e) {
        $this->error('Sincronizzazione Report interrotta; verificare connessione e dati.');
        return Command::FAILURE;
    }
})->purpose('Sincronizza automaticamente clienti e servizi Report');

Schedule::command('report:sync')->everyFifteenMinutes()->timezone('Europe/Rome')->withoutOverlapping(20);

Artisan::command('centro:notify-dossier-expiries', function (EmployeeDossierExpiryService $service) {
    $this->info($service->sendDueReminders().' promemoria del fascicolo inviati.');
})->purpose('Notify employees and superadmins of dossier document expiries');

Schedule::command('centro:notify-dossier-expiries')->dailyAt('09:00')->timezone('Europe/Rome')->withoutOverlapping();

Artisan::command('centro:clean-video-conversions', function () {
    $expired = DB::table('video_conversions')->where('expires_at', '<=', now(config('app.timezone'))->toDateTimeString())->where('status', '!=', 'processing')->pluck('id');
    foreach ($expired as $id) {
        Storage::disk('local')->deleteDirectory('video-conversions/'.$id);
    }
    DB::table('video_conversions')->whereIn('id', $expired)->delete();

    foreach (Storage::disk('local')->directories('video-conversions') as $directory) {
        $id = basename($directory);
        if (! DB::table('video_conversions')->where('id', $id)->exists()
            && Storage::disk('local')->lastModified($directory) < now()->subHours(2)->timestamp) {
            Storage::disk('local')->deleteDirectory($directory);
        }
    }
    $this->info($expired->count().' conversioni scadute rimosse.');
})->purpose('Elimina i video temporanei dopo due ore');

Schedule::command('centro:clean-video-conversions')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('centro:clean-airmail', function (AirmailStorage $storage) {
    if (! $storage->isConfigured()) {
        return;
    }
    $transfers = DB::table('airmail_transfers')
        ->whereIn('status', ['uploading', 'ready'])
        ->where(function ($query) {
            $query->where('expires_at', '<=', now())
                ->orWhere(fn ($draft) => $draft->where('status', 'uploading')->where('created_at', '<=', now()->subDay()));
        })->limit(50)->get();
    foreach ($transfers as $transfer) {
        try {
            $fileIds = DB::table('airmail_files')->where('transfer_id', $transfer->id)->pluck('id')->all();
            $storage->removeTransfer($transfer, $fileIds);
            DB::table('airmail_transfers')->where('id', $transfer->id)->update(['status' => 'expired', 'updated_at' => now()]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
    $this->info($transfers->count().' invii Airmail controllati.');
})->purpose('Elimina gli invii Airmail scaduti e i caricamenti abbandonati');

Schedule::command('centro:clean-airmail')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(function () {
    if (! Schema::hasTable('figma_settings') || ! Schema::hasColumn('figma_settings', 'token_expires_at')) {
        return;
    }

    $expiresAt = DB::table('figma_settings')->value('token_expires_at');
    if (! $expiresAt) {
        return;
    }

    $days = now('Europe/Rome')->startOfDay()->diffInDays($expiresAt, false);
    if ($days > 14) {
        return;
    }

    $type = $days < 0 ? 'figma_token_expired' : 'figma_token_expiring';
    $alreadySent = DB::table('notifications')
        ->where('type', $type)
        ->where('created_at', '>=', now()->subDays(7))
        ->exists();
    if ($alreadySent) {
        return;
    }

    $superadminIds = DB::table('user_roles')->where('role', 'superadmin')->pluck('user_id');
    $message = $days < 0
        ? 'Il token Figma è scaduto. Sostituiscilo in Impostazioni → Figma.'
        : "Il token Figma scade tra {$days} giorni. Preparane uno nuovo in Impostazioni → Figma.";

    app(CentroNotificationService::class)->notifyUsers($superadminIds, null, $type, $message);
})->dailyAt('09:00')->timezone('Europe/Rome')->name('figma-token-expiry-warning');

Artisan::command('centro:backup {frequency=manual}', function (CentroBackupService $backupService) {
    $frequency = $this->argument('frequency');

    if (! in_array($frequency, ['manual', 'weekly', 'monthly'], true)) {
        $this->error('Tipologia backup non valida. Usa manual, weekly o monthly.');

        return Command::FAILURE;
    }

    $backup = $backupService->create($frequency);
    $this->info(sprintf('Backup %s completato: %s', $frequency, $backup->id));

    return Command::SUCCESS;
})->purpose('Crea un backup SQL del database Centro LU3G');

Artisan::command('centro:privatize-files', function () {
    $moved = 0;
    $missing = 0;

    foreach (DB::table('project_files')->get(['id', 'path']) as $file) {
        if (! $file->path || Storage::disk('local')->exists($file->path)) {
            continue;
        }

        if (! Storage::disk('public')->exists($file->path)) {
            $missing++;

            continue;
        }

        Storage::disk('local')->put($file->path, Storage::disk('public')->get($file->path));
        Storage::disk('local')->setVisibility($file->path, 'private');
        Storage::disk('public')->delete($file->path);
        $moved++;
    }

    foreach (DB::table('profiles')->whereNotNull('avatar_url')->pluck('avatar_url') as $avatarUrl) {
        if (! str_starts_with((string) $avatarUrl, '/avatars/')) {
            continue;
        }

        $path = 'avatars/'.basename((string) $avatarUrl);
        if (Storage::disk('local')->exists($path)) {
            continue;
        }

        if (! Storage::disk('public')->exists($path)) {
            $missing++;

            continue;
        }

        Storage::disk('local')->put($path, Storage::disk('public')->get($path));
        Storage::disk('local')->setVisibility($path, 'private');
        Storage::disk('public')->delete($path);
        $moved++;
    }

    $this->info("File migrati nello storage privato: {$moved}");
    if ($missing > 0) {
        $this->warn("Riferimenti senza file trovato: {$missing}");
    }

    return Command::SUCCESS;
})->purpose('Sposta upload pubblici esistenti nello storage privato');

Artisan::command('centro:import-1password-csv
    {file : Percorso del CSV esportato da 1Password}
    {--vault=Import 1Password : Nome cassaforte di destinazione}
    {--user-email=luigi.pistone@lu3g.it : Utente creatore}
    {--limit=0 : Importa solo le prime N righe valide}
    {--dry-run : Legge il CSV senza scrivere nel database}
    {--skip-duplicates : Salta password gia presenti con stesso titolo, username e URL nella cassaforte}',
    function () {
        $file = (string) $this->argument('file');
        $vaultName = trim((string) $this->option('vault')) ?: 'Import 1Password';
        $userEmail = trim((string) $this->option('user-email'));
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');
        $skipDuplicates = (bool) $this->option('skip-duplicates');

        if (! Schema::hasTable('password_vaults') || ! Schema::hasTable('password_items')) {
            $this->error('Tabelle password non presenti. Esegui prima le migration.');

            return Command::FAILURE;
        }

        if (! is_file($file) || ! is_readable($file)) {
            $this->error('File CSV non trovato o non leggibile.');

            return Command::FAILURE;
        }

        $handle = fopen($file, 'rb');
        if (! $handle) {
            $this->error('Impossibile aprire il file CSV.');

            return Command::FAILURE;
        }

        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            fclose($handle);
            $this->error('CSV vuoto o non valido.');

            return Command::FAILURE;
        }

        $headers = array_map(fn ($header) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $header)), $headers);
        $normalizedHeaders = collect($headers)->mapWithKeys(fn ($header, $index) => [Str::lower($header) => $index]);
        $headerFor = function (array $names) use ($normalizedHeaders): ?int {
            foreach ($names as $name) {
                $index = $normalizedHeaders->get(Str::lower($name));
                if ($index !== null) {
                    return $index;
                }
            }

            return null;
        };

        $indexes = [
            'title' => $headerFor(['Title', 'Titolo']),
            'url' => $headerFor(['Url', 'URL']),
            'username' => $headerFor(['Username', 'Nome Utente']),
            'password' => $headerFor(['Password']),
            'notes' => $headerFor(['Notes', 'Note']),
            'type' => $headerFor(['Tipo']),
            'otp' => $headerFor(['OTPAuth', 'Prima Password Monouso']),
        ];

        foreach (['title', 'password'] as $required) {
            if ($indexes[$required] === null) {
                fclose($handle);
                $this->error("Colonna obbligatoria mancante: {$required}");

                return Command::FAILURE;
            }
        }

        $creator = $userEmail !== ''
            ? DB::table('users')->where('email', $userEmail)->first()
            : null;

        $vault = DB::table('password_vaults')->where('name', $vaultName)->first();
        $vaultId = $vault?->id ?? (string) Str::uuid();
        $now = now();

        $read = 0;
        $valid = 0;
        $imported = 0;
        $skipped = 0;
        $duplicates = 0;

        DB::transaction(function () use (
            $handle,
            $indexes,
            $vault,
            $vaultId,
            $vaultName,
            $creator,
            $now,
            $dryRun,
            $skipDuplicates,
            $limit,
            &$read,
            &$valid,
            &$imported,
            &$skipped,
            &$duplicates
        ) {
            if (! $dryRun && ! $vault) {
                DB::table('password_vaults')->insert([
                    'id' => $vaultId,
                    'name' => $vaultName,
                    'description' => 'Import automatico da CSV 1Password.',
                    'color' => '#0B6EF3',
                    'visibility' => 'personal',
                    'created_by' => $creator?->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            while (($row = fgetcsv($handle)) !== false) {
                $read++;
                $value = fn (string $key) => trim((string) ($row[$indexes[$key]] ?? ''));
                $title = $value('title');
                $password = $value('password');

                if ($title === '' || $password === '') {
                    $skipped++;

                    continue;
                }

                $valid++;
                if ($limit > 0 && $imported >= $limit) {
                    continue;
                }

                $url = $indexes['url'] !== null ? $value('url') : '';
                $username = $indexes['username'] !== null ? $value('username') : '';

                if ($skipDuplicates) {
                    $exists = DB::table('password_items')
                        ->where('password_vault_id', $vaultId)
                        ->where('title', $title)
                        ->where(function ($query) use ($username) {
                            $username === ''
                                ? $query->whereNull('username')->orWhere('username', '')
                                : $query->where('username', $username);
                        })
                        ->where(function ($query) use ($url) {
                            $url === ''
                                ? $query->whereNull('url')->orWhere('url', '')
                                : $query->where('url', $url);
                        })
                        ->exists();

                    if ($exists) {
                        $duplicates++;

                        continue;
                    }
                }

                if ($dryRun) {
                    $imported++;

                    continue;
                }

                $tags = collect([
                    $indexes['type'] !== null ? $value('type') : '',
                    $indexes['otp'] !== null && $value('otp') !== '' ? 'OTP' : '',
                ])->filter()->unique()->values()->all();

                $itemPayload = [
                    'id' => (string) Str::uuid(),
                    'password_vault_id' => $vaultId,
                    'title' => $title,
                    'url' => $url ?: null,
                    'username' => $username ?: null,
                    'encrypted_password' => Crypt::encryptString($password),
                    'notes' => ($indexes['notes'] !== null ? $value('notes') : '') ?: null,
                    'tags' => json_encode($tags),
                    'custom_fields' => json_encode([]),
                    'expires_at' => null,
                    'favorite' => false,
                    'client_id' => null,
                    'project_id' => null,
                    'created_by' => $creator?->id,
                    'updated_by' => $creator?->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (Schema::hasColumn('password_items', 'compromised_count')) {
                    $itemPayload['compromised_count'] = 0;
                }

                if (Schema::hasColumn('password_items', 'compromised_checked_at')) {
                    $itemPayload['compromised_checked_at'] = null;
                }

                DB::table('password_items')->insert($itemPayload);

                $imported++;
            }
        });

        fclose($handle);

        $this->info($dryRun ? 'Dry-run completato. Nessuna scrittura effettuata.' : 'Import completato.');
        $this->line("Righe lette: {$read}");
        $this->line("Righe valide: {$valid}");
        $this->line(($dryRun ? 'Importabili' : 'Importate').": {$imported}");
        $this->line("Saltate per dati mancanti: {$skipped}");
        $this->line("Duplicate saltate: {$duplicates}");
        $this->line("Cassaforte: {$vaultName}");

        return Command::SUCCESS;
    }
)->purpose('Importa password da un CSV esportato da 1Password');

Schedule::command('centro:backup weekly')->weeklyOn(1, '03:00');
Schedule::command('centro:backup monthly')->monthlyOn(1, '03:30');

// Isolated read-only polling; scheduling is explicitly opt-in.
Schedule::command('monitoring:capture')
    ->cron(config('monitoring.capture.interval_minutes', 5) === 60 ? '0 * * * *' : '*/'.config('monitoring.capture.interval_minutes', 5).' * * * *')
    ->when(fn () => config('monitoring.capture.enabled') === true)
    ->withoutOverlapping(5)->runInBackground();

Schedule::command('monitoring:email snapshot')->dailyAt('08:00')->timezone('Europe/Rome')->when(fn () => config('monitoring.email.enabled') === true)->withoutOverlapping(5)->runInBackground();
Schedule::command('monitoring:email events')->hourly()->when(fn () => config('monitoring.email.enabled') === true)->withoutOverlapping(5)->runInBackground();
Schedule::command('monitoring:email health')->hourlyAt(15)->when(fn () => config('monitoring.email.enabled') === true)->withoutOverlapping(5)->runInBackground();
