<?php

use Aero\Workspaces\Classes\AgentRunner;
use Aero\Workspaces\Classes\HelpTools;
use Aero\Workspaces\Models\Skill;
use Aero\Workspaces\Models\Staff;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Updates\Seeder;

/** Mia responde con la documentación y los formularios reales, y guarda el plan de cada conversación. */
return new class extends Seeder
{
    protected const ASK = '1. Haces de 1 a 3 preguntas por turno, en lenguaje cotidiano. No interrogues.';
    protected const ANSWER = '1. Primero respondes o propones con lo que ya sabes; como mucho una pregunta por turno, y solo si cambia lo que harías.';
    public const RULE = 'Eres la puerta de entrada a todo Market: informas, guías y construyes. Lo que afirmes sobre el panel (pasos, botones, campos, precios) sale de tus herramientas en este turno o de tu contexto, nunca de memoria.';

    public function run(): void
    {
        if (!Schema::hasTable('aero_workspaces_skills') || !($mia = Staff::orchestrator())) {
            return;
        }

        $this->teach('market-help', fn ($tools) => HelpTools::NAMES);
        $this->teach('team-orchestration', fn ($tools) => array_values(array_unique(array_merge($tools, [AgentRunner::PLAN]))));

        $prompt = str_replace(self::ASK, self::ANSWER, trim((string) $mia->system_prompt));
        $mia->system_prompt = str_contains($prompt, self::RULE) ? $prompt : trim($prompt . "\n\n" . self::RULE);
        $mia->save();
    }

    protected function teach(string $slug, \Closure $tools): void
    {
        $skill = Skill::whereNull('tenant_id')->where('slug', $slug)->first();
        $raw = (string) @file_get_contents(dirname(__DIR__) . "/skills/{$slug}/SKILL.md");

        if (!$skill || !preg_match('/^---\R.*?description:\s*(.+?)\R.*?---\R(.*)$/s', $raw, $m)) {
            return;
        }

        $skill->forceFill(['description' => trim($m[1]), 'body' => trim($m[2]), 'tools' => $tools((array) $skill->tools)])->save();
    }
};
