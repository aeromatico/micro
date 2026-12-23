<?php namespace Aero\Sites\Updates;

use October\Rain\Database\Updates\Seeder;
use Schema;

/**
 * Precio por modo (editable en Créditos → Acciones). Los montos son provisionales
 * hasta medir el costo real de cada modo.
 */
return new class extends Seeder
{
    public function run()
    {
        if (!class_exists(\Aero\Credits\Models\CreditAction::class) || !Schema::hasTable('aero_credits_actions')) {
            return;
        }

        $normal = \Aero\Credits\Models\CreditAction::where('code', 'sites.ai_landing')->first();
        if (!$normal) {
            return;
        }

        $turbo = \Aero\Credits\Models\CreditAction::firstOrNew(['code' => 'sites.ai_landing_turbo']);
        if (!$turbo->exists) {
            $turbo->fill(array_merge($normal->only(['plugin', 'category', 'credit_type_id', 'unit', 'is_active', 'is_public']), [
                'label' => 'Portada con IA (Turbo)', 'public_label' => 'Portada de tu sitio con IA (Turbo)', 'default_cost' => 600,
            ]))->save();
        }

        // Normal baja a su precio provisional solo si nadie lo cambió a mano.
        if ((int) $normal->default_cost === 600) {
            $normal->default_cost = 150;
        }
        $normal->label = 'Portada con IA (Normal)';
        $normal->public_label = 'Portada de tu sitio con IA (Normal)';
        $normal->save();
    }
};
