<?php

use October\Rain\Database\Updates\Migration;
use October\Rain\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Voces de Fish Audio que el administrador eligió (las de ElevenLabs salen de su cuenta).
        Schema::create('aero_viral_voices', function ($t) {
            $t->increments('id');
            $t->string('external_id', 40)->unique();
            $t->string('name', 80);
            $t->string('kind', 12)->default('native')->index();
            $t->string('gender', 10)->nullable();
            $t->string('description', 300)->nullable();
            $t->string('preview_path')->nullable();
            $t->timestamps();
        });

        Schema::create('aero_viral_voiceovers', function ($t) {
            $t->increments('id');
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('requested_by')->index();
            $t->string('requester_type', 10)->default('admin')->index();
            $t->string('voice', 48);
            $t->string('voice_name', 80);
            $t->text('text');
            $t->string('status', 20)->default('working')->index();
            $t->string('output_path')->nullable();
            $t->string('error_message', 400)->nullable();
            $t->unsignedInteger('credit_tx_id')->nullable();
            $t->timestamps();
        });

        // Aero.Credits es una dependencia blanda: sin él no hay cobro ni voces para el público.
        if (!class_exists(\Aero\Credits\Models\CreditAction::class) || !Schema::hasTable('aero_credits_actions')) {
            return;
        }
        $coin = \Aero\Credits\Models\CreditType::where('code', 'plata')->first();
        if ($coin && !\Aero\Credits\Models\CreditAction::where('code', 'viral.voice')->exists()) {
            (new \Aero\Credits\Models\CreditAction)->forceFill([
                'code' => 'viral.voice', 'label' => 'Voz IA (Viral)', 'public_label' => 'Voz IA', 'plugin' => 'Aero.Viral', 'category' => 'Voz',
                'credit_type_id' => $coin->id, 'default_cost' => 2, 'unit' => 'por audio', 'is_active' => true, 'is_public' => false,
            ])->save();
        }
    }

    public function down()
    {
        Schema::dropIfExists('aero_viral_voices');
        Schema::dropIfExists('aero_viral_voiceovers');
    }
};
