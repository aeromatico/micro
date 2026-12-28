<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

/** Sesiones de conversación con un agente. Lo ya conversado queda como la primera sesión de cada agente. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('aero_workspaces_sessions')) {
            Schema::create('aero_workspaces_sessions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('staff_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('title', 120)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'staff_id', 'updated_at']);
            });
        }

        if (!Schema::hasColumn('aero_workspaces_messages', 'session_id')) {
            Schema::table('aero_workspaces_messages', function (Blueprint $table) {
                $table->unsignedBigInteger('session_id')->nullable()->index()->after('staff_id');
            });
        }

        $threads = DB::table('aero_workspaces_messages')->whereNull('session_id')
            ->selectRaw('tenant_id, staff_id, min(created_at) as first_at, max(created_at) as last_at, min(id) as first_id')
            ->groupBy('tenant_id', 'staff_id')->get();

        foreach ($threads as $t) {
            $first = (string) DB::table('aero_workspaces_messages')->where('tenant_id', $t->tenant_id)->where('staff_id', $t->staff_id)
                ->where('role', 'user')->orderBy('id')->value('content');

            $id = DB::table('aero_workspaces_sessions')->insertGetId([
                'tenant_id'  => $t->tenant_id,
                'staff_id'   => $t->staff_id,
                'title'      => mb_substr(trim(preg_replace('/\s+/u', ' ', $first)), 0, 60) ?: 'Conversación anterior',
                'created_at' => $t->first_at,
                'updated_at' => $t->last_at,
            ]);

            DB::table('aero_workspaces_messages')->where('tenant_id', $t->tenant_id)->where('staff_id', $t->staff_id)
                ->whereNull('session_id')->update(['session_id' => $id]);
        }
    }

    public function down(): void
    {
    }
};
