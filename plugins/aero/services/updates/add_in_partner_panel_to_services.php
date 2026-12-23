<?php

use Illuminate\Database\Schema\Blueprint;
use October\Rain\Support\Facades\Schema;
use October\Rain\Database\Updates\Migration;

/** Mostrar el servicio dentro del panel de los sitios asociados (GET /api/v1/services/panels). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aero_services_services', function (Blueprint $table) {
            $table->boolean('in_partner_panel')->default(false)->after('in_megamenu');
        });
    }

    public function down(): void
    {
        Schema::table('aero_services_services', function (Blueprint $table) {
            $table->dropColumn('in_partner_panel');
        });
    }
};
