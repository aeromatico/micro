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
            $asked = Message::thread($tenantId, (int) $reply->staff_id)->where('session_id', $reply->session_id)
                ->where('role', 'user')->where('id', '<', $reply->id)->orderByDesc('id')->first();
            $screen = (array) ($asked?->meta['screen'] ?? []);
            $openForm = in_array($screen['action'] ?? '', ['create', 'update'], true) ? ($screen['path'] ?? null) : null;

            return static::screen($reply, $asked, $userId)
                . ($staff->is_orchestrator && $asked ? Preread::for((string) $asked->content, $tenantId, $userId, $openForm) : '')
                . ($staff->is_orchestrator ? SessionPlan::text($reply->session_id ? (int) $reply->session_id : null, $tenantId) . static::jobs($tenantId) . static::roster($tenantId) : '')
                . static::closing((bool) $staff->is_orchestrator);
        }
        catch (\Throwable $e) {
            \Log::warning('aero.workspaces: contexto incompleto para el agente: ' . $e->getMessage());

            return static::closing((bool) $staff->is_orchestrator);
        }
    }

    protected static function screen(Message $reply, ?Message $asked, ?int $userId): string
    {
        $screen = $asked?->meta['screen'] ?? null;

        if (empty($screen['path'])) {
            return '';
        }

        $name = PanelMap::label((int) $reply->tenant_id, $userId, $screen['path']) ?: $screen['path'];
        $doing = match ($screen['action'] ?? '') { 'create' => ', creando un registro nuevo', 'update' => ', editando un registro', default => '' };
        $text = "\n\n# Dónde está la persona\nTiene abierta en el panel la pantalla «{$name}» (`{$screen['path']}`){$doing}. "
            . '«Aquí», «este formulario» o «esta pantalla» es esa. Si pregunta por otra cosa, no la fuerces.';

        if ($doing !== '') {
            // El formulario abierto va completo: es lo que más se pregunta y ahorra una vuelta.
            $text .= Preread::form($screen['path'], (int) $reply->tenant_id, $userId);
        }

        return $text;
    }

    /** Lo que los agentes dejaron trabajando en segundo plano: sin esto Mia niega encargos que siguen en marcha. */
    protected static function jobs(int $tenantId): string
    {
        if (!\Schema::hasTable('aero_workspaces_runs')) {
            return '';
        }

        $names = ['landing' => 'Portada del sitio con IA'];
        $lines = [];

        foreach (\Aero\Workspaces\Models\Run::where('tenant_id', $tenantId)->where('created_at', '>=', now()->subDay())->orderByDesc('id')->limit(4)->get() as $run) {
            $minutes = (int) $run->created_at->diffInMinutes($run->finished_at ?: now(), true);
            $lines[] = '- ' . ($names[$run->area] ?? $run->area) . ': ' . match ($run->status) {
                'done'  => "terminada (tardó {$minutes} min); " . static::landingState($tenantId, $run),
                'error', 'failed' => 'falló' . ($run->error ? ': ' . \Str::limit($run->error, 120) : ''),
                default => "EN MARCHA desde hace {$minutes} min; no encargues otra",
            };
        }

        return $lines ? "\n\n# Trabajos en segundo plano (últimas 24 h)\n" . implode("\n", $lines) : '';
    }

    /** Si lo generado sigue en borrador o el sitio ya tiene una portada publicada después. */
    protected static function landingState(int $tenantId, $run): string
    {
        $live = class_exists(\Aero\Sites\Models\Release::class) && \Schema::hasTable('aero_sites_releases') ? \Aero\Sites\Models\Release::publishedFor($tenantId) : null;

        return $live && $run->finished_at && $live->published_at >= $run->finished_at
            ? 'la portada YA ESTÁ PUBLICADA y es la que ven los visitantes'
            : 'está en borrador hasta que la persona la publique';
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
        return "\n\n# Forma\nLa primera frase ya resuelve la pregunta, en palabras de quien usa el panel (sin rutas, códigos de permiso ni nombres técnicos). No supongas si es hombre o mujer: «puedes hacerlo», no «tú misma». Entre 60 y 150 palabras; un plan puede ser algo más largo. Lo secundario ofrécelo como opción, no lo cuentes de entrada."
            . "\n\n# Cómo cierras cada respuesta\n"
            . 'Termina con una línea aparte de 2 a 4 opciones que la persona puede tocar; cada una se envía tal cual como si ella la escribiera:' . "\n"
            . '`>> opciones: Vendo comida | Vendo ropa | Vendo servicios`' . "\n"
            . 'Que sean los pasos siguientes más probables de ESTA conversación, concretas y distintas entre sí, de hasta 45 letras. Si preguntaste algo, son las respuestas posibles. '
            . 'Si propusiste un plan, la primera es empezarlo. Nunca «Otra cosa», «Más información» ni «Gracias». No las repitas en el texto.'
            . ($boss ? "\n\n# Antes de decir «no puedo»\nLos datos de contacto del negocio los lees tú (sites_contact_get). Guardarlos, igual que páginas, portada y productos, lo hace Iván si está contratado: pide el dato y ofrece encargárselo, además de decir dónde se cambia en el panel. No prometas revisar algo más tarde: solo trabajas cuando la persona escribe.\n"
                . "\nSi una tarea le toca a un agente que la persona NO tiene, añade antes (máximo dos): `>> agente: slug | qué haría aquí, en una frase`. "
                . 'La pantalla muestra su ficha con el precio y el botón para contratarlo: no des el enlace ni contrates tú.' : '');
    }
}
