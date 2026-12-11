<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monitoring_email_settings', function (Blueprint $t) {
            $t->uuid('connection_id')->primary();
            $t->boolean('enabled')->default(false);
            $t->timestamps();
        });
        Schema::create('monitoring_email_deliveries', function (Blueprint $t) {
            $t->uuid('connection_id');
            $t->string('kind', 20);
            $t->string('fingerprint', 64);
            $t->string('dedupe_key', 100)->nullable();
            $t->unsignedBigInteger('last_event_id')->default(0);
            $t->timestamp('last_attempt_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->string('error_code')->nullable();
            $t->primary(['connection_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_email_deliveries');
        Schema::dropIfExists('monitoring_email_settings');
    }
};
