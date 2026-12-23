<?php

use Aero\Workspaces\Models\Skill;
use Aero\Workspaces\Models\Staff;
use October\Rain\Database\Updates\Seeder;

/** Iván también edita la portada propia del sitio (herramientas de Classes\LandingTools). */
return new class extends Seeder
{
    public function run(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('aero_workspaces_skills') || !($staff = Staff::where('slug', 'ivan')->first())) {
            return;
        }

        $raw = (string) @file_get_contents(dirname(__DIR__) . '/skills/landing-editor/SKILL.md');
        if (!preg_match('/^---\R.*?description:\s*(.+?)\R.*?---\R(.*)$/s', $raw, $m)) {
            return;
        }

        $skill = Skill::firstOrNew(['tenant_id' => null, 'slug' => 'landing-editor']);
        $skill->forceFill([
            'kind' => 'official', 'name' => 'Editor de portada', 'description' => trim($m[1]),
            'body' => trim($m[2]), 'tools' => \Aero\Workspaces\Classes\LandingTools::NAMES,
        ])->save();

        $staff->skills()->syncWithoutDetaching([$skill->id]);
    }
};
