<?php

use Aero\Workspaces\Models\Skill;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Updates\Seeder;

/** La guía de ayuda aprovecha lo que ya se leyó antes de llamar al modelo (classes/Preread.php). */
return new class extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('aero_workspaces_skills')) {
            return;
        }

        $skill = Skill::whereNull('tenant_id')->where('slug', 'market-help')->first();
        $raw = (string) @file_get_contents(dirname(__DIR__) . '/skills/market-help/SKILL.md');

        if ($skill && preg_match('/^---\R.*?---\R(.*)$/s', $raw, $m)) {
            $skill->forceFill(['body' => trim($m[1])])->save();
        }
    }
};
