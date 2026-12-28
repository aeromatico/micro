<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_video_presets', function ($t) {
            $t->increments('id');
            $t->string('name', 80);
            $t->string('slug', 90)->unique();
            $t->mediumText('config');
            $t->timestamps();
        });

        Schema::create('aero_viral_ai_videos', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('preset_id')->nullable()->index();
            $t->unsignedInteger('requested_by')->index();
            $t->string('title', 80);
            $t->mediumText('config');
            $t->string('status', 20)->default('queued')->index();
            $t->string('output_path')->nullable();
            $t->string('error_message', 400)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_ai_videos');
        Schema::dropIfExists('aero_viral_video_presets');
    }
};
