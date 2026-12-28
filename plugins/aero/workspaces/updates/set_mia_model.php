<?php

use Aero\Workspaces\Models\Settings;
use Aero\Workspaces\Models\Staff;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Updates\Seeder;

/** Mia usaba el modelo por defecto, que casi nunca consultaba la documentación. Solo si nadie eligió otro. */
return new class extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('aero_workspaces_staff') || !($mia = Staff::orchestrator()) || $mia->model_code || !Settings::modelProfile('claude_haiku')) {
            return;
        }

        $mia->model_code = 'claude_haiku';
        $mia->fallback_model_code = $mia->fallback_model_code ?: (Settings::modelProfile('code_normal') ? 'code_normal' : null);
        $mia->save();
    }
};
