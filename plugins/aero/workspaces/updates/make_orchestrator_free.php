<?php

use October\Rain\Database\Updates\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Conversar con la orquestadora es gratis; los agentes a los que delega siguen cobrando su tarifa. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('aero_workspaces_staff', 'fee_mode') && Schema::hasColumn('aero_workspaces_staff', 'is_orchestrator')) {
            DB::table('aero_workspaces_staff')->where('is_orchestrator', true)->update(['fee_mode' => 'free', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
    }
};
