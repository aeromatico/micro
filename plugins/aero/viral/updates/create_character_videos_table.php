<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('aero_viral_characters', function ($t) {
            $t->string('heygen_avatar_id', 80)->nullable();
            $t->string('heygen_avatar_type', 30)->nullable();
            $t->string('heygen_voice_id', 80)->nullable();
        });

        Schema::create('aero_viral_videos', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('character_id')->index();
            $t->unsignedInteger('requested_by')->index();
            $t->text('script');
            $t->string('voice_id', 80)->nullable();
            $t->text('options')->nullable();
            $t->string('status', 20)->default('queued')->index();
            $t->string('provider_ref', 80)->nullable();
            $t->string('output_path')->nullable();
            $t->string('error_message', 400)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_videos');
        Schema::table('aero_viral_characters', function ($t) {
            $t->dropColumn(['heygen_avatar_id', 'heygen_avatar_type', 'heygen_voice_id']);
        });
    }
};
