<?php

namespace App\Console\Commands;

use App\Models\ApiConnection;
use App\Services\MonitoringAccess;
use App\Services\MonitoringCapture;
use App\Services\MonitoringEmail;
use App\Services\MonitoringSmtpTransport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class TestMonitoringEmail extends Command
{
    protected $signature = 'monitoring:email-test {connection : Explicit connection ID} {--preview-hash= : SHA-256 of reviewed data and has_more}';
    protected $description = 'Send one explicitly requested Monitoring snapshot test; automatic flags remain disabled';

    public function handle(MonitoringEmail $reports, MonitoringSmtpTransport $transport): int
    {
        if (config('monitoring.capture.enabled') !== false || config('monitoring.email.enabled') !== false) {
            $this->error('Test requires both automatic flags disabled.');
            return self::FAILURE;
        }
        $id = $this->argument('connection');
        $lock = Cache::lock('monitoring:email-test:'.$id, 300);
        if (!$lock->get()) return self::FAILURE;
        $attempt = ['connection_id' => $id, 'kind' => 'test'];
        try {
            if (DB::table('monitoring_email_deliveries')->where($attempt)->exists()) {
                $this->error('A test attempt already exists. No resend.');
                return self::FAILURE;
            }
            $connection = ApiConnection::findOrFail($id);
            $mail = $transport->resolve();
            if (!$mail || DB::table('monitoring_email_settings')->where('connection_id', $id)->where('enabled', true)->exists()) return self::FAILURE;
            $report = $reports->preview($connection, 'snapshot');
            if (!$report['data']['data']) return self::FAILURE;
            $hash = hash('sha256', json_encode(['data' => $report['data']['data'], 'has_more' => $report['data']['has_more']], JSON_THROW_ON_ERROR));
            if (!hash_equals($hash, (string) $this->option('preview-hash'))) {
                $this->error('Preview changed or not approved. No send.');
                return self::FAILURE;
            }
            $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->value('id');
            $current = ApiConnection::findOrFail($id);
            if (!$user || MonitoringCapture::fingerprint($current, $user) !== $report['fingerprint'] ||
                !app(\App\Services\CommonApiAccess::class)->ownerEnabled($current)) return self::FAILURE;
            // Reserve the attempt before contacting SMTP. A crash or ambiguous SMTP
            // result must not trigger an automatic or manual duplicate via this command.
            DB::table('monitoring_email_deliveries')->insert([...$attempt, 'fingerprint' => $report['fingerprint'], 'dedupe_key' => 'single_test', 'last_attempt_at' => now(), 'error_code' => 'unconfirmed']);
            try {
                $sent = Mail::build($mail['smtp'])->raw('Report di prova autorizzato Centro Monitoring.', function ($message) use ($mail, $report) {
                    $message->from($mail['from'])->to(MonitoringAccess::EMAIL)->subject('[CENTRO MONITORING] TEST')
                        ->attachData(json_encode($report['data'], JSON_THROW_ON_ERROR), 'centro-monitoring.json', ['mime' => 'application/json']);
                });
                if (!$sent) throw new \RuntimeException('Message not accepted.');
            } catch (\Throwable) {
                DB::table('monitoring_email_deliveries')->where($attempt)->update(['error_code' => 'delivery_unconfirmed']);
                $this->error('SMTP acceptance not confirmed. No resend.');
                return self::FAILURE;
            }
            DB::table('monitoring_email_deliveries')->where($attempt)->update(['last_success_at' => now(), 'error_code' => null]);
            $this->info('SMTP accepted one test from '.$mail['from'].'; records='.count($report['data']['data']));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Monitoring test stopped. No automatic retry.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
