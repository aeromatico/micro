<?php namespace Aero\Viral\Updates;

use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('aero_viral_opportunities')) {
            Schema::create('aero_viral_opportunities', function (Blueprint $t) {
                $t->id();
                $t->uuid('uuid')->unique();
                $t->string('track', 16)->index();                  // shorts | live
                $t->string('title', 140);
                $t->text('description')->nullable();
                $t->string('department', 64)->nullable();
                $t->string('city', 96)->nullable();
                $t->string('rate_model', 24);                      // per_second | per_hour | commission_fixed | commission_percent
                $t->decimal('rate_amount', 10, 2);                 // lo que cobra el creador (Bs, o % si commission_percent)
                $t->decimal('fee_percent', 5, 2)->default(20);     // gestión de la plataforma, se suma al monto de la marca
                $t->unsignedSmallInteger('slots')->default(1);     // cuántos videos o lives pide
                $t->string('contact_name', 120);
                $t->string('company', 140)->nullable();
                $t->string('phone', 32);
                $t->string('email', 160);
                $t->string('status', 16)->default('pending')->index(); // pending | approved | rejected | closed
                $t->text('review_notes')->nullable();
                $t->unsignedBigInteger('reviewer_id')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
            });
        }
    }

    public function down()
    {
        // Sin rollback: el esquema solo avanza con october:migrate.
    }
};
