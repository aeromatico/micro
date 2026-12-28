<?php

use Aero\Connector\Models\Connector;
use October\Rain\Database\Updates\Seeder;

return new class extends Seeder
{
    public function run()
    {
        if (!class_exists(Connector::class) || !\Schema::hasTable((new Connector)->getTable()) || Connector::where('name', 'Viral · DeepSeek')->exists()) {
            return;
        }
        Connector::create([
            'name' => 'Viral · DeepSeek', 'type' => 'ai_openai_compatible', 'provider_hint' => 'deepseek',
            'base_url' => 'https://api.deepseek.com', 'config' => ['model' => 'deepseek-v4-flash'], 'is_enabled' => true,
        ]);
    }
};
