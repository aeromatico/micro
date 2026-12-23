<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Models\Run;
use October\Rain\Exception\ApplicationException;

/**
 * Cola de trabajos largos de agentes, común a todas las áreas. Un área se registra
 * con el evento `aero.workspaces.registerRunAreas` devolviendo
 * [clave => [
 *   'free'     => int   ejecuciones gratis por tenant,
 *   'action'   => string  acción de Aero.Credits para las siguientes,
 *   'model'    => string,
 *   'modes'    => [clave => ['action' => string, 'model' => string, 'free' => bool]]  (opcional:
 *                 el pedido elige con brief['mode']; 'free' dice si gasta las gratis),
 *   'skill'    => string  skill que usa el ejecutor,
 *   'prompt'   => fn (Run): string,
 *   'files'    => fn (Run): array [nombre => contenido]  (opcional),
 *   'complete' => fn (Run, string $zipPath): array  guarda el resultado,
 * ]]
 */
class Runs
{
    public const STALE_MINUTES = 30;
    protected const HEARTBEAT = 'aero.workspaces.runner_seen';

    public static function area(string $key): array
    {
        foreach ((array) \Event::fire('aero.workspaces.registerRunAreas') as $areas) {
            if (isset($areas[$key])) {
                return $areas[$key];
            }
        }

        throw new ApplicationException('Esa función no está disponible.');
    }

    /** ¿Hay un ejecutor conectado para ese proveedor? Sin él no se aceptan pedidos (no se cobra lo que nadie hará). */
    public static function available(?string $model = null): bool
    {
        $providers = (array) \Cache::get(self::HEARTBEAT);

        return (string) config('aero.workspaces::runner_token') !== '' && $providers
            && ($model === null || in_array(static::provider($model), $providers, true));
    }

    public static function provider(string $model): string
    {
        return str_starts_with($model, 'deepseek') ? 'deepseek' : 'anthropic';
    }

    /** Latido del ejecutor, con los proveedores que puede atender. */
    public static function seen(array $providers): void
    {
        \Cache::put(self::HEARTBEAT, array_values(array_intersect($providers, ['anthropic', 'deepseek'])), 180);
    }

    /** La acción, el modelo y si gasta las gratis, según el modo pedido. */
    public static function mode(string $key, array $brief): array
    {
        $area = static::area($key);
        if (empty($area['modes'])) {
            return ['action' => $area['action'], 'model' => $area['model'], 'free' => true];
        }

        return $area['modes'][$brief['mode'] ?? ''] ?? reset($area['modes']);
    }

    public static function freeLeft(int $tenantId, string $key): int
    {
        // Solo gastan las gratis los trabajos que no se cobraron.
        $used = Run::where('tenant_id', $tenantId)->where('area', $key)->where('status', '!=', 'failed')->whereNull('credit_tx_id')->count();

        return max(0, (int) (static::area($key)['free'] ?? 0) - $used);
    }

    /** Encola un trabajo: gratis mientras queden, y si no, cobra antes (se devuelve si falla). */
    public static function enqueue(int $tenantId, string $key, array $brief, ?int $userId = null): Run
    {
        $mode = static::mode($key, $brief);

        // Un trabajo a la vez por tenant y área: evita saltarse las gratis con clics simultáneos.
        $lock = \Cache::lock('aero.workspaces.run.' . $key . '.' . $tenantId, 30);
        if (!$lock->get()) {
            throw new ApplicationException('Ya estamos procesando tu pedido.');
        }

        try {
            if (Run::where('tenant_id', $tenantId)->where('area', $key)->whereIn('status', ['pending', 'running'])->exists()) {
                throw new ApplicationException('Ya hay un trabajo en curso: espera a que termine.');
            }

            $free = $mode['free'] && static::freeLeft($tenantId, $key) > 0;
            $run = Run::create(['tenant_id' => $tenantId, 'user_id' => $userId, 'area' => $key, 'status' => 'pending', 'brief' => $brief, 'model' => $mode['model']]);

            if (!$free) {
                try {
                    $tx = \Aero\Credits\Classes\Credits::charge($tenantId, $mode['action'], [
                        'source_plugin'   => 'Aero.Workspaces',
                        'idempotency_key' => 'run-' . $run->id,
                    ]);
                    $run->update(['credit_tx_id' => $tx->id]);
                }
                catch (\Aero\Credits\Classes\Exceptions\InsufficientCreditsException $e) {
                    $run->delete();
                    throw new ApplicationException('No te alcanzan los créditos. Recarga en tu billetera y vuelve a intentarlo.');
                }
            }

            return $run;
        }
        finally {
            $lock->release();
        }
    }

    /** Entrega al ejecutor el siguiente pendiente, de forma atómica. */
    public static function claim(array $providers): ?Run
    {
        static::seen($providers);

        foreach (Run::where('status', 'running')->where('claimed_at', '<', now()->subMinutes(self::STALE_MINUTES))->get() as $stale) {
            static::fail($stale, 'El trabajo tardó demasiado y se canceló.');
        }

        $next = Run::where('status', 'pending')->orderBy('id')->get()
            ->first(fn ($run) => in_array(static::provider((string) $run->model), $providers, true));
        if (!$next) {
            return null;
        }

        $won = Run::where('id', $next->id)->where('status', 'pending')->update(['status' => 'running', 'claimed_at' => now()]);

        return $won ? $next->fresh() : null;
    }

    public static function complete(Run $run, string $zipPath, array $usage = []): Run
    {
        try {
            $result = (static::area($run->area)['complete'])($run, $zipPath);
        }
        catch (\Throwable $e) {
            \Log::warning('Aero.Workspaces run ' . $run->id . ': ' . $e->getMessage());
            return static::fail($run, $e->getMessage(), $usage);
        }

        $run->update(['status' => 'done', 'result' => $result, 'finished_at' => now()] + static::usage($usage));

        return $run;
    }

    public static function fail(Run $run, string $reason, array $usage = []): Run
    {
        // Solo quien cambia el estado reembolsa (nunca dos veces).
        $won = Run::where('id', $run->id)->whereIn('status', ['pending', 'running'])->update(['status' => 'failed']);

        if ($won) {
            $run->update(['error' => mb_substr($reason, 0, 1000), 'finished_at' => now()] + static::usage($usage));

            if ($run->credit_tx_id && ($tx = \Aero\Credits\Models\CreditTransaction::find($run->credit_tx_id))) {
                \Aero\Credits\Classes\Credits::refund($tx, 'El trabajo no se completó.');
            }
        }

        return $run->fresh();
    }

    protected static function usage(array $usage): array
    {
        return [
            'input_tokens'  => max(0, (int) ($usage['input_tokens'] ?? 0)),
            'output_tokens' => max(0, (int) ($usage['output_tokens'] ?? 0)),
            'cost_usd'      => max(0, (float) ($usage['cost_usd'] ?? 0)),
        ];
    }
}
