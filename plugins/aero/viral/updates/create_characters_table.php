<?php namespace Aero\Viral\Updates;

use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('aero_viral_characters')) {
            Schema::create('aero_viral_characters', function (Blueprint $t) {
                $t->id();
                $t->uuid('uuid')->unique();
                $t->string('name', 120);
                $t->text('description')->nullable();                    // tipo de personaje
                $t->unsignedSmallInteger('outfit_count')->default(1);   // variantes numeradas en el collage
                $t->unsignedSmallInteger('outfit_number')->default(1);  // variante elegida
                $t->boolean('is_active')->default(true)->index();
                $t->timestamps();
            });
        }
        // Foto, collage de outfits y video demo van en system_files (attachOne).
    }

    public function down()
    {
        // Sin rollback: el esquema solo avanza con october:migrate.
    }
};
