<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('smtp_test_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('operation_id')->index();
            $table->string('user_id', 64)->index();
            $table->string('recipient', 254);
            $table->string('status', 32);
            $table->string('message_id', 255)->nullable();
            $table->unsignedSmallInteger('smtp_code')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('smtp_test_attempts'); }
};
