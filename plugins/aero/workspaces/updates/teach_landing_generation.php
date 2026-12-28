<?php

use Aero\Workspaces\Models\Skill;
use Aero\Workspaces\Models\Staff;
use October\Rain\Database\Updates\Seeder;

/** Iván crea y cambia la portada con IA: refresca sus skills y le añade la regla al prompt. */
return new class extends Seeder
{
    public const RULE = 'La portada (página de inicio) se crea y se cambia con el skill «Editor de portada»: léelo cuando la pidan. Crearla con IA puede costar créditos: di el costo y espera el «sí».';

    public function run(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('aero_workspaces_skills') || !($staff = Staff::where('slug', 'ivan')->first())) {
            return;
        }

        foreach (['landing-editor' => \Aero\Workspaces\Classes\LandingTools::NAMES, 'web-builder' => null] as $slug => $tools) {
            $skill = Skill::whereNull('tenant_id')->where('slug', $slug)->first();
            $raw = (string) @file_get_contents(dirname(__DIR__) . '/skills/' . $slug . '/SKILL.md');
            if (!$skill || !preg_match('/^---\R.*?description:\s*(.+?)\R.*?---\R(.*)$/s', $raw, $m)) {
                continue;
            }

            $skill->forceFill(['description' => trim($m[1]), 'body' => trim($m[2])] + ($tools ? ['tools' => $tools] : []))->save();
        }

        $prompt = trim((string) $staff->system_prompt);
        if (!str_contains($prompt, self::RULE)) {
            $staff->system_prompt = trim($prompt . "\n\n" . self::RULE);
            $staff->save();
        }
    }
};
