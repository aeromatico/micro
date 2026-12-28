<?php

use Aero\Workspaces\Models\Skill;
use Aero\Workspaces\Models\Staff;
use October\Rain\Database\Updates\Seeder;

/** Mia responde dudas de la plataforma con la misma información que la «Ayuda guiada». */
return new class extends Seeder
{
    public const RULE = 'Las preguntas sobre cómo usar Market y los problemas del panel las respondes tú misma con el skill «Ayuda de Market»: ahí no se delega.';

    public function run(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('aero_workspaces_skills') || !($mia = Staff::orchestrator())) {
            return;
        }

        $raw = (string) @file_get_contents(dirname(__DIR__) . '/skills/market-help/SKILL.md');
        if (!preg_match('/^---\R.*?description:\s*(.+?)\R.*?---\R(.*)$/s', $raw, $m)) {
            return;
        }

        $skill = Skill::firstOrNew(['tenant_id' => null, 'slug' => 'market-help']);
        $skill->forceFill([
            'kind' => 'official', 'name' => 'Ayuda de Market', 'description' => trim($m[1]),
            'body' => trim($m[2]), 'tools' => \Aero\Workspaces\Classes\HelpTools::NAMES,
        ])->save();
        $mia->skills()->syncWithoutDetaching([$skill->id]);

        $prompt = trim((string) $mia->system_prompt);
        if (!str_contains($prompt, self::RULE)) {
            $mia->system_prompt = trim($prompt . "\n\n" . self::RULE);
            $mia->save();
        }
    }
};
