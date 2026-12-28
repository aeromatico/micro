<?php

use Aero\Workspaces\Models\Settings;
use Aero\Workspaces\Models\Staff;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Updates\Seeder;

/**
 * GPT-4.1 se apaga el 14-ene-2027: los agentes sin modelo propio pasan a Claude Haiku 5.5, e Iván también
 * (con Sonnet costaba más de lo que cobra). Los perfiles de DeepSeek van a su proveedor directo, donde la
 * entrada repetida casi no cuesta. Solo cambia lo que seguía con los valores anteriores.
 */
return new class extends Seeder
{
    public const HAIKU = 'anthropic/claude-haiku-5-5';

    public function run(): void
    {
        if (!Schema::hasTable('aero_workspaces_staff') || !class_exists(\Aero\Connector\Models\Connector::class) || !Schema::hasTable('aero_connector_connectors')) {
            return;
        }

        $gateway = ($id = Settings::agentConnectorId()) ? \Aero\Connector\Models\Connector::find($id) : null;

        if ($gateway && $gateway->provider_hint === 'cloudflare_ai_gateway' && Settings::modelProfile('claude_haiku')) {
            if (!Settings::agentModel()) {
                Settings::set('agent_model', self::HAIKU);
            }

            if (($gateway->config['model'] ?? null) === 'openai/gpt-4.1') {
                $gateway->config = ['model' => self::HAIKU] + (array) $gateway->config;
                $gateway->save();
            }

            Staff::where('slug', 'ivan')->where('model_code', 'claude_sonnet')->update(['model_code' => 'claude_haiku']);
        }

        $deepseek = \Aero\Connector\Models\Connector::where('provider_hint', 'deepseek')->where('type', 'ai_openai_compatible')->where('is_enabled', true)->orderBy('id')->first();

        if ($deepseek) {
            $rows = (array) Settings::get('models', []);

            foreach ($rows as &$row) {
                if (str_starts_with((string) ($row['model'] ?? ''), 'deepseek/')) {
                    $row['model'] = substr($row['model'], strlen('deepseek/'));
                    $row['connector_id'] = $deepseek->id;
                }
            }

            Settings::set('models', $rows);
        }
    }
};
