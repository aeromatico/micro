<?php

use Illuminate\Database\Schema\Blueprint;
use October\Rain\Support\Facades\Schema;
use October\Rain\Database\Updates\Migration;

/** Orden propio en los paneles de socios, sin mover el orden del sitio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aero_services_services', function (Blueprint $table) {
            $table->unsignedSmallInteger('partner_order')->default(0)->after('in_partner_panel');
        });
    }

    public function down(): void
    {
        Schema::table('aero_services_services', function (Blueprint $table) {
            $table->dropColumn('partner_order');
        });
    }
};
