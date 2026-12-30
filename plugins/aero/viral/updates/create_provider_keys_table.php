<?php

use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_provider_keys', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider', 30)->index();
            $table->string('label', 120);
            $table->text('api_key_enc');
            $table->boolean('is_active')->default(true);
            $table->string('last_status', 20)->nullable();
            $table->string('last_message', 500)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });

        // Las llaves que guardaba Aero.Producer pasan tal cual (mismo cifrado).
        if (Schema::hasTable('aero_producer_credentials')) {
            $columns = ['provider', 'label', 'api_key_enc', 'is_active', 'last_status', 'last_message', 'last_checked_at', 'created_at', 'updated_at'];
            foreach (Db::table('aero_producer_credentials')->whereNull('tenant_id')->orderBy('id')->get($columns) as $row) {
                Db::table('aero_viral_provider_keys')->insert((array) $row);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_provider_keys');
    }
};
