<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('aero_viral_logos', function ($t) {
            $t->unsignedInteger('credit_tx_id')->nullable();
        });

        // Aero.Credits es una dependencia blanda: sin él no hay cobro ni logos para el público.
        if (!class_exists(\Aero\Credits\Models\CreditAction::class) || !Schema::hasTable('aero_credits_actions')) {
            return;
        }
        $coin = \Aero\Credits\Models\CreditType::where('code', 'plata')->first();
        foreach (['viral.logo' => ['Logo IA (Viral)', 'Logo IA', 5], 'viral.logo.turbo' => ['Logo IA turbo (Viral)', 'Logo IA turbo', 10]] as $code => [$label, $public, $cost]) {
            if ($coin && !\Aero\Credits\Models\CreditAction::where('code', $code)->exists()) {
                (new \Aero\Credits\Models\CreditAction)->forceFill([
                    'code' => $code, 'label' => $label, 'public_label' => $public, 'plugin' => 'Aero.Viral', 'category' => 'Logo',
                    'credit_type_id' => $coin->id, 'default_cost' => $cost, 'unit' => 'por pedido', 'is_active' => true, 'is_public' => false,
                ])->save();
            }
        }
    }

    public function down()
    {
        Schema::table('aero_viral_logos', function ($t) {
            $t->dropColumn('credit_tx_id');
        });
    }
};
