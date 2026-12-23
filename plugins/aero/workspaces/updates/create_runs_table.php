<?php namespace Aero\Workspaces\Updates;

use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;
use Schema;

/** Ejecuciones largas de agentes (las corre un ejecutor externo y aislado). */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('aero_workspaces_runs')) {
            return;
        }

        Schema::create('aero_workspaces_runs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('area', 40);
            $table->string('status', 12)->default('pending'); // pending | running | done | failed
            $table->mediumText('brief')->nullable();
            $table->text('result')->nullable();
            $table->text('error')->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->unsignedBigInteger('credit_tx_id')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'area', 'status']);
            $table->index(['status', 'id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('aero_workspaces_runs');
    }
};
