<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monitoring_capture_states', function (Blueprint $t) {
            $t->uuid('connection_id')->primary();
            $t->string('fingerprint', 64);
            $t->uuid('generation');
            $t->timestamp('last_success_at')->nullable();
        });
        Schema::create('monitoring_capture_attempts', function (Blueprint $t) {
            $t->uuid('connection_id')->primary();
            $t->timestamp('last_attempt_at')->nullable();
            $t->string('error_code')->nullable();
        });
        Schema::create('monitoring_records', function (Blueprint $t) {
            $t->uuid('connection_id');
            $t->string('module', 40);
            $t->string('entity_id', 36);
            $t->text('payload');
            $t->primary(['connection_id', 'module', 'entity_id']);
        });
        Schema::create('monitoring_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->uuid('connection_id')->index();
            $t->string('module', 40);
            $t->string('entity_id', 36);
            $t->string('event_type', 50);
            $t->text('changed_fields');
            $t->timestamp('changed_at');
            $t->index(['connection_id', 'module', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_events');
        Schema::dropIfExists('monitoring_capture_attempts');
        Schema::dropIfExists('monitoring_records');
        Schema::dropIfExists('monitoring_capture_states');
    }
};
