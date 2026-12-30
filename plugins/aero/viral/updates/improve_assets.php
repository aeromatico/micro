<?php namespace Aero\Viral\Updates;

use October\Rain\Database\Updates\Migration;
use Schema;

/** Recursos: la descripción admite una indicación completa y se guarda lo que la IA ve en cada imagen. */
class ImproveAssets extends Migration
{
    public function up()
    {
        Schema::table('aero_viral_assets', function ($table) {
            $table->string('description', 300)->nullable()->change();
            $table->string('seen', 200)->nullable();
        });
    }

    public function down()
    {
        // La descripción se queda en 300: acortarla cortaría textos.
        Schema::table('aero_viral_assets', function ($table) {
            $table->dropColumn('seen');
        });
    }
}
