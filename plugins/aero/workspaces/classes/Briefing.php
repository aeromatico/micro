<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Models\Message;
use Aero\Workspaces\Models\Staff;

/**
 * Lo que un agente debe saber en ESTE turno para responder con precisión: dónde está
 * la persona, qué plan llevan, a quién puede sugerir (con su precio) y cómo cerrar la
 * respuesta para que la pantalla ofrezca el siguiente paso.
 */
class Briefing
{
    public static function for(Staff $staff, Message $reply, ?int $userId): string
    {
        $tenantId = (int) $reply->tenant_id;

        try {
            return static::screen($reply, $userId)
                . ($staff->is_orchestrator ? SessionPlan::text($reply->session_id ? (int) $reply->session_id : null, $tenantId) . static::roster($tenantId) : '')
                . static::closing((bool) $staff->is_orchestrator);
        }
        catch (\Throwable $e) {
            \Log::warning('aero.workspaces: contexto incompleto para el agente: ' . $e->getMessage());

            return static::closing((bool) $staff->is_orchestrator);
        }
    }

    protected static function screen(Message $reply, ?int $userId): string
    {
        $asked = Message::thread((int) $reply->tenant_id, (int) $reply->staff_id)->where('session_id', $reply->session_id)
            ->where('role', 'user')->where('id', '<', $reply->id)->orderByDesc('id')->first();
        $screen = $asked?->meta['screen'] ?? null;

        if (empty($screen['path'])) {
            return '';
        }

        $name = PanelMap::label((int) $reply->tenant_id, $userId, $screen['path']) ?: $screen['path'];
        $doing = match ($screen['action'] ?? '') { 'create' => ', creando un registro nuevo', 'update' => ', editando un registro', default => '' };
        $text = "\n\n# Dónde está la persona\nTiene abierta en el panel la pantalla «{$name}» (`{$screen['path']}`){$doing}. "
            . '«Aquí», «este formulario» o «esta pantalla» es esa. Si pregunta por otra cosa, no la fuerces.';

        if ($doing !== '') {
            $form = HelpTools::form(['screen' => $screen['path']], (int) $reply->tenant_id, ['user_id' => $userId]);
            $labels = array_map(fn ($f) => $f['label'] . (!empty($f['required']) ? '*' : ''), $form['fields'] ?? []);

            if ($labels) {
                $text .= "\nCampos que ve (* obligatorio): " . implode(', ', array_slice($labels, 0, 40)) . '. El detalle está en `panel_form`.';
            }
        }

        return $text;
    }

    /** Todo el plantel en pocas líneas: así sugiere a la persona correcta sin gastar una vuelta. */
    protected static function roster(int $tenantId): string
    {
        $charging = Billing::active();
        $lines = [];

        foreach (Workspace::market($tenantId) as $a) {
            $credit = $a['fee']['credit_label'] ?: 'créditos';
            $state = match (true) {
                $a['status'] === 'training' => 'en entrenamiento, aún no se puede contratar',
                $a['hired']                 => 'YA contratado',
                !$a['plan_ok']              => 'requiere plan ' . implode(' o ', array_column($a['plans'], 'name')),
                default                     => 'por contratar' . ($charging ? ($a['hire_fee'] > 0 ? " ({$a['hire_fee']} {$credit}, una vez)" : ' (sin costo)') : ''),
            };
            $fee = $charging && $a['live'] ? ($a['chat_fee'] > 0 ? " · {$a['chat_fee']} {$credit} por respuesta" : ' · responder no cuesta') : '';
            $lines[] = "- `{$a['slug']}` {$a['name']}, {$a['role']} — {$state}{$fee}. " . \Str::limit(trim(preg_replace('/\s+/u', ' ', $a['bio'])), 150);
        }

        return $lines ? "\n\n# Agentes (estado y precio al día)\n" . implode("\n", $lines) : '';
    }

    protected static function closing(bool $boss): string
    {
        return "\n\n# Cómo cierras cada respuesta\n"
            . 'Termina con una línea aparte de 2 a 4 opciones que la persona puede tocar; cada una se envía tal cual como si ella la escribiera:' . "\n"
            . '`>> opciones: Vendo comida | Vendo ropa | Vendo servicios`' . "\n"
            . 'Que sean los pasos siguientes más probables de ESTA conversación, concretas y distintas entre sí, de hasta 45 letras. Si preguntaste algo, son las respuestas posibles. '
            . 'Si propusiste un plan, la primera es empezarlo. Nunca «Otra cosa», «Más información» ni «Gracias». No las repitas en el texto.'
            . ($boss ? "\nSi una tarea le toca a un agente que la persona NO tiene, añade antes (máximo dos): `>> agente: slug | qué haría aquí, en una frase`. "
                . 'La pantalla muestra su ficha con el precio y el botón para contratarlo: no des el enlace ni contrates tú.' : '');
    }
}
