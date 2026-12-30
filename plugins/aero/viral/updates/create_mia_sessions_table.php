<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_mia_sessions', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->string('owner', 64)->index();
            $t->string('area', 30);
            $t->string('title', 80)->nullable();
            $t->mediumText('messages')->nullable();
            $t->mediumText('form')->nullable();
            $t->timestamps();
            $t->index('updated_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_mia_sessions');
    }
};
