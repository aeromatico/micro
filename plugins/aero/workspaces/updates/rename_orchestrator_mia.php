<?php

use Aero\Workspaces\Models\Skill;
use October\Rain\Database\Updates\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La orquestadora pasa a llamarse Mia (nombre, slug, prompt, textos y skill). La conversación se conserva: va por id. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('aero_workspaces_staff', 'is_orchestrator')) {
            return;
        }

        $row = DB::table('aero_workspaces_staff')->where('is_orchestrator', true)->first();

        if (!$row || $row->name === 'Mia') {
            return;
        }

        $rename = fn (string $v) => preg_replace('/\b' . preg_quote($row->name, '/') . '\b/u', 'Mia', $v);
        $changes = ['name' => 'Mia', 'updated_at' => now()];

        foreach (['description', 'system_prompt', 'guide'] as $column) {
            if (!empty($row->{$column})) {
                $changes[$column] = $rename($row->{$column});
            }
        }

        if (!DB::table('aero_workspaces_staff')->where('slug', 'mia')->exists()) {
            $changes['slug'] = 'mia';
        }

        DB::table('aero_workspaces_staff')->where('id', $row->id)->update($changes);

        if (Schema::hasTable('aero_workspaces_skills')) {
            $skill = Skill::whereNull('tenant_id')->where('slug', 'team-orchestration')->first();

            if ($skill) {
                $skill->forceFill(['body' => $rename((string) $skill->body)])->save();
            }
        }
    }

    public function down(): void
    {
    }
};
