<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // requested_by apunta a dos tablas distintas: administrador del panel o usuario del sitio.
        Schema::table('aero_viral_ai_videos', function ($t) {
            $t->string('requester_type', 10)->default('admin')->index();
        });
    }

    public function down()
    {
        Schema::table('aero_viral_ai_videos', function ($t) {
            $t->dropColumn('requester_type');
        });
    }
};
