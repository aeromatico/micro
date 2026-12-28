<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Models\ChatSession;

/**
 * El plan que la persona y la orquestadora tienen entre manos, guardado en la
 * conversación: sobrevive a mensajes largos y la persona ve en qué paso va.
 */
class SessionPlan
{
    public const STATUSES = ['pending', 'doing', 'done'];
    protected const MAX_STEPS = 8;

    public static function tool(): array
    {
        return [
            'description' => 'Guarda el plan de esta conversación (la persona lo ve como lista de pasos). Úsala al proponer un plan de 2 o más pasos y cada vez que un paso avance o termine. Envía siempre la lista completa; `steps` vacío lo descarta. Devuelve el costo total ya calculado: di ese, no sumes tú.',
            'parameters'  => ['type' => 'object', 'properties' => [
                'title' => ['type' => 'string', 'description' => 'Qué se quiere lograr, en pocas palabras.'],
                'steps' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'title'  => ['type' => 'string', 'description' => 'Qué se hace, en una frase corta y sin el precio (se muestra aparte).'],
                    'agent'  => ['type' => 'string', 'description' => 'slug del agente que lo hace; vacío si lo hace la persona.'],
                    'status' => ['type' => 'string', 'enum' => static::STATUSES],
                ], 'required' => ['title', 'status']]],
            ], 'required' => ['title', 'steps']],
            'handler'     => null,
        ];
    }

    public static function save(?int $sessionId, int $tenantId, array $args): array
    {
        $session = $sessionId ? ChatSession::where('tenant_id', $tenantId)->find($sessionId) : null;

        if (!$session) {
            return ['error' => 'Esta conversación no puede guardar un plan.'];
        }

        $steps = [];

        foreach (array_slice((array) ($args['steps'] ?? []), 0, static::MAX_STEPS) as $step) {
            $title = is_array($step) && is_scalar($step['title'] ?? null) ? trim((string) $step['title']) : '';

            if ($title !== '') {
                $steps[] = [
                    'title'  => \Str::limit($title, 140, '…'),
                    'agent'  => mb_substr((string) (is_scalar($step['agent'] ?? null) ? $step['agent'] : ''), 0, 60),
                    'status' => in_array($step['status'] ?? '', static::STATUSES, true) ? $step['status'] : 'pending',
                ];
            }
        }

        $total = static::price($tenantId, $steps);
        $title = is_scalar($args['title'] ?? null) ? trim((string) $args['title']) : '';
        $session->plan = $steps ? ['title' => mb_substr($title ?: 'Tu plan', 0, 100), 'steps' => $steps, 'total' => $total] : null;
        $session->save();

        return ['saved' => true, 'steps' => count($steps)] + ($total !== '' ? ['total_cost' => $total, 'note' => 'Una respuesta por paso; las imágenes con IA van aparte.'] : []);
    }

    /**
     * Pone a cada paso su precio y devuelve el total. Lo calcula el servidor con las tarifas
     * vigentes: una respuesta por paso, más la contratación (una vez) de quien no esté en el equipo.
     */
    protected static function price(int $tenantId, array &$steps): string
    {
        if (!$steps || !Billing::active()) {
            return '';
        }

        $agents = collect(Workspace::market($tenantId))->keyBy('slug');
        $totals = [];
        $hiring = [];

        foreach ($steps as &$step) {
            if (!($a = $agents->get($step['agent']))) {
                continue;
            }

            $credit = $a['fee']['credit_label'] ?: 'créditos';
            $parts = [];
            $sum = $a['chat_fee'];

            if (!$a['hired'] && !isset($hiring[$a['slug']]) && $a['hire_fee'] > 0) {
                $hiring[$a['slug']] = true;
                $sum += $a['hire_fee'];
                $parts[] = "contratar {$a['hire_fee']}";
            }

            $totals[$credit] = ($totals[$credit] ?? 0) + $sum;
            $step['cost'] = $sum > 0 ? "{$sum} {$credit}" . ($parts ? ' (incluye ' . implode($parts) . ')' : '') : 'gratis';
        }

        return implode(' + ', array_map(fn ($credit, $n) => "{$n} {$credit}", array_keys(array_filter($totals)), array_filter($totals)));
    }

    /** El plan vigente, para el contexto del agente. */
    public static function text(?int $sessionId, int $tenantId): string
    {
        $plan = $sessionId ? ChatSession::where('tenant_id', $tenantId)->find($sessionId)?->plan : null;

        if (empty($plan['steps'])) {
            return '';
        }

        $marks = ['pending' => '[ ]', 'doing' => '[en curso]', 'done' => '[hecho]'];
        $lines = array_map(fn ($s) => "- {$marks[$s['status']]} {$s['title']}" . ($s['agent'] ? " ({$s['agent']}" . (isset($s['cost']) ? ", {$s['cost']}" : '') . ')' : ''), $plan['steps']);

        return "\n\n# Plan en curso: {$plan['title']}\n" . implode("\n", $lines) . (!empty($plan['total']) ? "\nCosto total calculado: {$plan['total']}." : '') . "\nRetómalo sin volver a preguntar lo ya acordado; si la persona pregunta otra cosa, respóndela y vuelve al plan.";
    }
}
