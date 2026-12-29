<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('aero_viral_ads', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('parent_id')->nullable();
            $t->unsignedInteger('requested_by')->index();
            $t->string('requester_type', 10)->default('admin')->index();
            $t->mediumText('config');
            $t->mediumText('concepts')->nullable();
            $t->string('status', 20)->default('queued')->index();
            $t->string('error_message', 400)->nullable();
            $t->unsignedInteger('credit_tx_id')->nullable();
            $t->timestamps();
        });

        // Aero.Credits es una dependencia blanda: sin él no hay cobro ni anuncios para el público.
        if (!class_exists(\Aero\Credits\Models\CreditAction::class) || !Schema::hasTable('aero_credits_actions')) {
            return;
        }
        $coin = \Aero\Credits\Models\CreditType::where('code', 'plata')->first();
        foreach (['viral.ad' => ['Anuncio IA (Viral)', 'Anuncio IA', 5], 'viral.ad.turbo' => ['Anuncio IA turbo (Viral)', 'Anuncio IA turbo', 10]] as $code => [$label, $public, $cost]) {
            if ($coin && !\Aero\Credits\Models\CreditAction::where('code', $code)->exists()) {
                (new \Aero\Credits\Models\CreditAction)->forceFill([
                    'code' => $code, 'label' => $label, 'public_label' => $public, 'plugin' => 'Aero.Viral', 'category' => 'Anuncio',
                    'credit_type_id' => $coin->id, 'default_cost' => $cost, 'unit' => 'por pedido', 'is_active' => true, 'is_public' => false,
                ])->save();
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_ads');
    }
};
