<?php namespace Aero\Viral\Updates;

use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('aero_viral_characters') && Schema::hasColumn('aero_viral_characters', 'outfit_number')) {
            Schema::table('aero_viral_characters', function (Blueprint $t) {
                $t->dropColumn('outfit_number');
            });
        }
    }

    public function down()
    {
        // Sin rollback: el esquema solo avanza con october:migrate.
    }
};
