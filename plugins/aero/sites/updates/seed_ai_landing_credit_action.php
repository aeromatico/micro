<?php namespace Aero\Sites\Updates;

use October\Rain\Database\Updates\Seeder;
use Schema;

/** Precio de cada portada con IA pasadas las gratis (editable en Créditos → Acciones). */
return new class extends Seeder
{
    public function run()
    {
        if (!class_exists(\Aero\Credits\Models\CreditAction::class) || !Schema::hasTable('aero_credits_actions')) {
            return;
        }

        $type = \Aero\Credits\Models\CreditType::where('code', 'bronce')->first();
        if (!$type) {
            return;
        }

        \Aero\Credits\Models\CreditAction::firstOrCreate(['code' => 'sites.ai_landing'], [
            'label'          => 'Portada generada con IA',
            'public_label'   => 'Portada de tu sitio con IA',
            'plugin'         => 'Aero.Sites',
            'category'       => 'Inteligencia artificial',
            'credit_type_id' => $type->id,
            'default_cost'   => 600,
            'unit'           => 'por generación',
            'is_active'      => 1,
            'is_public'      => 1,
        ]);
    }
};
