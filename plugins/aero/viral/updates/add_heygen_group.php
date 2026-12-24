<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('aero_viral_characters', 'heygen_group_id')) {
            Schema::table('aero_viral_characters', function ($t) {
                $t->string('heygen_group_id', 80)->nullable()->unique();
            });
        }
    }

    public function down()
    {
        // Sin rollback: el esquema solo avanza con october:migrate.
    }
};
