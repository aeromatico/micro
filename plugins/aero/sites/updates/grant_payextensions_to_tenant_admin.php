<?php

use October\Rain\Database\Updates\Migration;

/**
 * El tenant descarga los plugins de tienda (Aero.PayExtensions): permiso a
 * tenant_admin y el módulo en todo plan que ya incluye cobros. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!class_exists(\Aero\PayExtensions\Plugin::class)) {
            return;
        }

        $roles = \Backend\Models\UserRole::whereIn('code', ['tenant_admin', 'tenant_admin_pro'])->get();
        foreach ($roles as $role) {
            $role->permissions = array_merge($role->permissions ?? [], ['aero.payextensions.use' => 1]);
            $role->save();
        }

        // Un plan con plugins = null no restringe nada: no se toca.
        foreach (\Aero\Sites\Models\Plan::all() as $plan) {
            if (is_array($plan->plugins) && in_array('Aero.Pay', $plan->plugins, true)
                && !in_array('Aero.PayExtensions', $plan->plugins, true)) {
                $plan->plugins = array_values(array_merge($plan->plugins, ['Aero.PayExtensions']));
                $plan->save();
            }
        }
    }

    public function down(): void
    {
    }
};
