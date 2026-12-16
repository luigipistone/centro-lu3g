<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_training_access', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->uuid('granted_by');
            $table->timestamp('created_at');
        });
        Schema::create('ai_training_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('drive_id');
            $table->string('folder_id');
            $table->string('file_id')->unique();
            $table->string('name');
            $table->unsignedBigInteger('size');
            $table->uuid('uploaded_by');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_training_files');
        Schema::dropIfExists('ai_training_access');
    }
};
