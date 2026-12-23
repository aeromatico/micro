<?php namespace Aero\Sites\Updates;

use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;
use Schema;

/** Versiones de la portada de un sitio: generadas con IA o subidas por el cliente. */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('aero_sites_releases')) {
            return;
        }

        Schema::create('aero_sites_releases', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('source', 10);                  // ai | upload
            $table->string('status', 12)->default('draft'); // draft | published
            $table->string('key', 40);
            $table->string('label', 190)->nullable();
            $table->text('report')->nullable();
            $table->unsignedInteger('files_count')->default(0);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_sites_releases');
    }
};
