<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ai_monitoring_connections', 'ai_monitoring_grants'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dateTime('expires_at')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        $tables = ['ai_monitoring_connections', 'ai_monitoring_grants'];
        foreach ($tables as $name) {
            if (DB::table($name)->whereNull('expires_at')->exists()) {
                throw new RuntimeException('Resolve AI Monitoring records without expiration before rolling back.');
            }
        }

        foreach ($tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dateTime('expires_at')->nullable(false)->change();
            });
        }
    }
};
