<?php

namespace App\Console\Commands;

use App\Models\ApiConnection;
use App\Services\MonitoringAccess;
use App\Services\MonitoringCapture;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CaptureMonitoring extends Command
{
    protected $signature = 'monitoring:capture';
    protected $description = 'Capture authorized monitoring state without changing business records or sending mail';

    public function handle(MonitoringCapture $capture): int
    {
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->where('account_status', 'active')->value('id');
        if (!$user || !MonitoringAccess::role($user)) return self::SUCCESS;
        $lock = \Illuminate\Support\Facades\Cache::lock('monitoring:capture', 300);
        if (!$lock->get()) return self::SUCCESS;
        $failed = false;
        $started = microtime(true);
        try {
            ApiConnection::where('kind', 'general')->whereJsonContains('scopes', 'monitoring:read')->whereNull('revoked_at')->where('expires_at', '>', now())->each(function ($c) use ($capture, $user, &$failed, $started) {
            if (microtime(true) - $started > 45) return false;
            if (!in_array('monitoring:read', $c->scopes, true)) return;
            try {
                $capture->run($c, $user);
                DB::table('monitoring_capture_attempts')->updateOrInsert(['connection_id' => $c->id], ['last_attempt_at' => now(), 'error_code' => null]);
            } catch (\Throwable) {
                $failed = true;
                DB::table('monitoring_capture_attempts')->updateOrInsert(['connection_id' => $c->id], ['last_attempt_at' => now(), 'error_code' => 'capture_failed']);
            }
            });
        } finally { $lock->release(); }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
