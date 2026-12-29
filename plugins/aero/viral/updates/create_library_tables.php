<?php namespace Aero\Viral\Updates;

use Illuminate\Support\Facades\DB;
use October\Rain\Database\Updates\Migration;
use Schema;

/** Biblioteca de recursos por cuenta (carpetas y archivos) y dueño de las plantillas de video. */
class CreateLibraryTables extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_folders', function ($table) {
            $table->increments('id');
            $table->string('account', 40);
            $table->string('name', 60);
            $table->timestamps();
            $table->unique(['account', 'name']);
        });
        Schema::create('aero_viral_assets', function ($table) {
            $table->increments('id');
            $table->integer('folder_id')->unsigned()->index();
            $table->uuid('uuid')->unique();
            $table->string('name', 160);
            $table->string('ext', 8);
            $table->string('mime', 80);
            $table->string('kind', 10);
            $table->string('role', 20)->nullable();
            $table->string('description', 90)->nullable();
            $table->bigInteger('size')->unsigned();
            $table->integer('width')->unsigned()->nullable();
            $table->integer('height')->unsigned()->nullable();
            $table->timestamps();
        });
        Schema::table('aero_viral_video_presets', function ($table) {
            $table->string('account', 40)->nullable();
        });
        // Las plantillas que ya existen son de la plataforma.
        $master = Schema::hasTable('aero_sites_tenants') ? DB::table('aero_sites_tenants')->where('handle', 'master')->value('id') : null;
        DB::table('aero_viral_video_presets')->update(['account' => 'tenant:' . (int) $master]);
    }

    public function down()
    {
        Schema::table('aero_viral_video_presets', function ($table) {
            $table->dropColumn('account');
        });
        Schema::dropIfExists('aero_viral_assets');
        Schema::dropIfExists('aero_viral_folders');
    }
}
