<?php

namespace App\Console\Commands;

use App\Models\ApiConnection;
use App\Services\MonitoringEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SendMonitoringEmail extends Command
{
    protected $signature = 'monitoring:email {kind : snapshot, events or health}';
    protected $description = 'Deliver only explicitly enabled monitoring reports';

    public function handle(MonitoringEmail $service): int
    {
        if (!config('monitoring.email.enabled')) return self::SUCCESS;
        $kind = $this->argument('kind');
        if (!in_array($kind, ['snapshot', 'events', 'health'], true)) return self::FAILURE;
        $lock = Cache::lock('monitoring:email', 300);
        if (!$lock->get()) return self::SUCCESS;
        try {
            foreach (DB::table('monitoring_email_settings')->where('enabled', true)->pluck('connection_id') as $id) {
                $c = ApiConnection::find($id);
                if ($c && $c->enabled()) {
                    try { $service->deliver($c, $kind); } catch (\Throwable) { $this->error('Monitoring delivery skipped.'); }
                }
            }
        } finally { $lock->release(); }
        return self::SUCCESS;
    }
}
