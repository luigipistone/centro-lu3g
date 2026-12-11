<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_monitoring_owners', function (Blueprint $t) {
            $t->uuid('owner_id')->primary();
            $t->uuid('capture_id')->unique();
        });
        Schema::create('ai_monitoring_connections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('owner_id')->index();
            $t->string('name', 120);
            $t->text('scopes');
            $t->text('policy');
            $t->string('password_hash');
            $t->uuid('version');
            // MariaDB 10.5 can implicitly attach ON UPDATE to the first TIMESTAMP.
            $t->dateTime('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_access_at')->nullable();
            $t->timestamps();
            $t->index(['owner_id', 'revoked_at', 'expires_at'], 'ai_monitoring_owner_active');
        });
        Schema::create('ai_monitoring_oauth_clients', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->text('redirect_uris');
            $t->dateTime('created_at');
        });
        Schema::create('ai_monitoring_grants', function (Blueprint $t) {
            $t->string('digest', 64)->primary();
            $t->uuid('connection_id')->index();
            $t->uuid('client_id')->nullable();
            $t->uuid('family')->index();
            $t->string('kind', 16);
            $t->string('fingerprint', 64);
            $t->text('context')->nullable();
            $t->dateTime('expires_at')->index();
            $t->timestamp('used_at')->nullable();
        });
        Schema::create('ai_monitoring_access_logs', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->uuid('connection_id')->index();
            $t->string('channel', 16);
            $t->string('operation', 24);
            $t->unsignedSmallInteger('status');
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        foreach (['monitoring_events', 'monitoring_records', 'monitoring_capture_attempts', 'monitoring_capture_states'] as $table) {
            DB::table($table)->whereIn('connection_id', DB::table('ai_monitoring_owners')->select('capture_id'))->delete();
        }
        foreach (['ai_monitoring_access_logs', 'ai_monitoring_grants', 'ai_monitoring_oauth_clients', 'ai_monitoring_connections', 'ai_monitoring_owners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
