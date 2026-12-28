<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('aero_viral_ai_videos', function ($t) {
            $t->unsignedInteger('credit_tx_id')->nullable();
        });

        // Aero.Credits es una dependencia blanda: sin él no hay cobro ni videos para el público.
        if (class_exists(\Aero\Credits\Models\CreditAction::class) && Schema::hasTable('aero_credits_actions') && !\Aero\Credits\Models\CreditAction::where('code', 'viral.video')->exists()) {
            $coin = \Aero\Credits\Models\CreditType::where('code', 'plata')->first();
            if ($coin) {
                $action = new \Aero\Credits\Models\CreditAction;
                $action->forceFill([
                    'code' => 'viral.video', 'label' => 'Video IA (Viral)', 'public_label' => 'Video IA',
                    'plugin' => 'Aero.Viral', 'category' => 'Video', 'credit_type_id' => $coin->id,
                    'default_cost' => 10, 'unit' => 'por video', 'is_active' => true, 'is_public' => false,
                ])->save();
            }
        }
    }

    public function down()
    {
        Schema::table('aero_viral_ai_videos', function ($t) {
            $t->dropColumn('credit_tx_id');
        });
    }
};
