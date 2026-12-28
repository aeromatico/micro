<?php

use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('aero_workspaces_sessions') && !Schema::hasColumn('aero_workspaces_sessions', 'plan')) {
            Schema::table('aero_workspaces_sessions', function (Blueprint $table) {
                $table->text('plan')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('aero_workspaces_sessions', 'plan')) {
            Schema::table('aero_workspaces_sessions', function (Blueprint $table) {
                $table->dropColumn('plan');
            });
        }
    }
};
