<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_logos', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('parent_id')->nullable();
            $t->unsignedInteger('requested_by')->index();
            $t->string('requester_type', 10)->default('admin')->index();
            $t->mediumText('config');
            $t->mediumText('concepts')->nullable();
            $t->string('status', 20)->default('queued')->index();
            $t->string('error_message', 400)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_logos');
    }
};
