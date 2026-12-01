<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testing_site_deletions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('requested_by');
            $table->string('folder');
            $table->string('database_name');
            $table->string('fingerprint', 64);
            $table->string('active_folder')->nullable()->unique();
            $table->string('status')->default('pending');
            $table->text('message')->nullable();
            $table->string('backup_reference')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testing_site_deletions');
    }
};
