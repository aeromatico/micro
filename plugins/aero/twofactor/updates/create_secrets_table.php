<?php

use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('aero_twofactor_secrets')) {
            return;
        }

        Schema::create('aero_twofactor_secrets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('backend_user_id')->unique();
            $table->text('secret');                          // cifrado (Crypt)
            $table->text('recovery_codes')->nullable();      // json de HMAC, un solo uso
            $table->unsignedBigInteger('last_step')->default(0); // impide reutilizar un código
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aero_twofactor_secrets');
    }
};
