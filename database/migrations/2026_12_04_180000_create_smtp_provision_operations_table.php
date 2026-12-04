<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('smtp_provision_operations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id', 64)->index();
            $table->string('domain', 253);
            $table->string('local_part', 64);
            $table->text('password_encrypted');
            $table->string('status', 32)->default('running');
            $table->json('result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('smtp_provision_operations'); }
};
