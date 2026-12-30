<?php namespace Aero\Viral\Classes\Mia;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Ads\AdBilling;
use Aero\Viral\Classes\ViralAi;
use Aero\Viral\Models\MiaSession;
use ApplicationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Mia en viral: conversa, bosqueja y propone valores para el formulario. No genera ni cobra; conversar es gratis.
 * Cada proyecto es una sesión, también sin cuenta (al entrar pasa a la cuenta).
 */
class Mia
{
    public const MAX_TEXT = 2000;
    protected const MAX_MESSAGES = 120;
    protected const HISTORY = 24;
    protected const PER_HOUR = ['guest' => 40, 'user' => 120, 'tenant' => 600];
    protected const MARK = '<<<DATOS>>>';

    public static function owner(): string
    {
        $guest = session('viral_mia_guest');
        if ($account = Account::current()) {
            if ($guest) {
                MiaSession::where('owner', 'guest:' . $guest)->update(['owner' => $account->key()]);
                session()->forget('viral_mia_guest');
            }

            return $account->key();
        }
        if (!$guest) {
            session(['viral_mia_guest' => $guest = Str::random(40)]);
        }

        return 'guest:' . $guest;
    }

    public static function find(string $uuid): MiaSession
    {
        return MiaSession::where('owner', self::owner())->where('uuid', $uuid)->first() ?? throw new ApplicationException('Ese proyecto ya no existe.');
    }

    /** Proyectos recientes de un área. */
    public static function recent(string $area): array
    {
        return MiaSession::where('owner', self::owner())->where('area', $area)->latest('updated_at')->limit(12)->get(['uuid', 'title', 'updated_at'])
            ->map(static fn ($s) => ['id' => $s->uuid, 'title' => $s->title ?: 'Proyecto', 'date' => $s->updated_at->timezone('America/La_Paz')->format('d/m H:i')])->all();
    }

    public static function present(MiaSession $session): array
    {
        return ['id' => $session->uuid, 'title' => $session->title ?: 'Proyecto', 'messages' => (array) $session->messages, 'form' => (object) (array) $session->form];
    }

    /**
     * $input: area, session, message, fields, resources, note, watch (etiquetas de los campos que acaba de cambiar).
     * $onText recibe el texto visible acumulado. Devuelve null si solo observaba y no tiene nada que decir.
     */
    public static function reply(array $input, callable $onText): ?array
    {
        $area = is_string($input['area'] ?? null) ? $input['area'] : '';
        if (!Guide::card($area)) {
            throw new ApplicationException('Mia no está disponible en esta página.');
        }
        $owner = self::owner();
        self::limit($owner);
        $watch = Str::limit(implode(', ', array_filter((array) ($input['watch'] ?? []), 'is_string')), 200);
        $message = is_string($input['message'] ?? null) ? trim(mb_substr($input['message'], 0, self::MAX_TEXT)) : '';
        if ($message === '' && $watch === '') {
            throw new ApplicationException('Escribe tu mensaje.');
        }

        $session = !empty($input['session']) && is_string($input['session']) ? self::find($input['session']) : null;
        if (!$session && $message === '') {
            return null;
        }
        if (!$session) {
            $session = new MiaSession;
            $session->uuid = (string) Str::uuid();
            $session->owner = $owner;
            $session->area = $area;
        }
        $messages = (array) $session->messages;
        if (count($messages) >= self::MAX_MESSAGES) {
            if ($message === '') {
                return null;
            }
            throw new ApplicationException('Este proyecto ya tiene una conversación muy larga. Empieza uno nuevo.');
        }

        $lock = Cache::lock('viral-mia:' . $session->uuid, 120);
        if (!$lock->get()) {
            throw new ApplicationException('Espera a que termine la respuesta anterior.');
        }
        try {
            $fields = Form::clean($input['fields'] ?? []);
            $context = self::context($area, $fields, $input);
            $chat = [['role' => 'system', 'content' => Guide::system()]];
            foreach (array_slice($messages, -self::HISTORY) as $m) {
                $chat[] = ['role' => $m['role'] === 'user' ? 'user' : 'assistant', 'content' => $m['role'] === 'user' ? $m['content'] : self::pack($m)];
            }
            // Recordado al final porque ahí es donde más caso hace.
            $dock = "\n\n[Recuerda: " . (Guide::card($area)['dock'] ? 'si propones o cambias el guion o el encargo, muestra el bosquejo completo una sola vez, entre :::bosquejo y :::. ' : '')
                . 'Todo texto que propongas para el formulario va también en `campos`. Termina con la línea ' . self::MARK . ' y su JSON.]';
            $chat[] = ['role' => 'user', 'content' => $context . ($message !== ''
                ? "\n[Mensaje de la persona]\n" . $message . $dock
                : "\n[Aviso automático: la persona no escribió nada; acaba de cambiar en el formulario: {$watch}]\n"
                    . "Revisa SOLO eso que cambió, comparándolo con la guía del estilo o formato elegido y con lo conversado. Coméntalo en 1 o 2 frases, con el arreglo concreto, si pasa algo de esto: "
                    . "es mucho más largo o corto de lo que pide el estilo; suena a folleto o usa frases abstractas; no engancha al inicio o no dice qué hacer al final; contradice lo conversado; "
                    . "tiene un dato que parece error; o el estilo elegido necesita algo que falta. Si nada de eso ocurre, si aún está a medias o si ya lo comentaste, responde únicamente: OK")];

            $text = ViralAi::ask('normal', $chat, 3000, 90, $message === '' ? null : static fn ($t) => $onText(self::visible($t)));
            if ($message !== '' && !str_contains($text, '<<<')) {
                // Se olvidó de los datos del final: se le piden aparte, lo ya escrito no cambia.
                $chat[] = ['role' => 'assistant', 'content' => $text];
                $chat[] = ['role' => 'user', 'content' => 'Falta el final. Responde solo con la línea ' . self::MARK . ' y su JSON, con lo que propusiste en ese mensaje.'];
                try {
                    $rest = ViralAi::ask('normal', $chat, 2000, 40);
                    $text .= "\n" . self::MARK . "\n" . trim(str_replace(self::MARK, '', $rest));
                } catch (\RuntimeException) {
                    // Sin los datos la respuesta igual sirve.
                }
            }
            $answer = self::parse($text, $fields);
            if ($message === '' && preg_match('/^\W*ok\W*$/iu', $answer['content'])) {
                return null;
            }
            if ($answer['content'] === '') {
                throw new \RuntimeException('Respuesta vacía de la IA.');
            }

            $now = now()->toIso8601String();
            $message !== '' && $messages[] = ['id' => Str::random(8), 'role' => 'user', 'content' => $message, 'at' => $now];
            $messages[] = $reply = ['id' => Str::random(8), 'role' => 'assistant', 'content' => $answer['content'], 'fields' => $answer['fields'],
                'options' => $answer['options'], 'note' => $message === '', 'at' => $now];
            $session->messages = $messages;
            $session->title = $answer['title'] ?: ($session->title ?: Str::limit($message, 50));
            $fields && $session->form = array_filter(array_map(static fn ($f) => $f['value'], $fields), static fn ($v) => $v !== '');
            $session->save();

            return ['session' => $session->uuid, 'title' => $session->title, 'message' => $reply];
        } finally {
            $lock->release();
        }
    }

    protected static function limit(string $owner): void
    {
        $type = strtok($owner, ':');
        // Sin cuenta se limita por conexión: borrar las cookies no da más mensajes.
        $key = 'viral-mia:' . ($type === 'guest' ? request()->ip() : $owner);
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR[$type] ?? 40)) {
            throw new ApplicationException('Conversamos mucho en poco tiempo. Sigue en unos minutos' . ($type === 'guest' ? ' o entra a tu cuenta.' : '.'));
        }
        RateLimiter::hit($key, 3600);
    }

    protected static function context(string $area, array $fields, array $input): string
    {
        $out = "[Área: {$area}, modo " . (Guide::card($area)['dock'] ? 'orquestador' : 'asistente') . ". Formulario en este momento]\n" . Form::describe($fields);
        if (!empty($fields['script']['value'])) {
            // La cuenta la hace el servidor: los modelos cuentan mal.
            $words = count(preg_split('/\s+/u', $fields['script']['value'], -1, PREG_SPLIT_NO_EMPTY));
            $out .= "El guion escrito tiene {$words} palabras" . ($area === 'videos' ? ', unos ' . (int) ceil($words / 2.3 + 4) . ' s de video' : '') . ".\n";
        }
        $files = [];
        foreach (array_slice(is_array($input['resources'] ?? null) ? $input['resources'] : [], 0, 24) as $file) {
            $part = static fn ($k, $max) => is_array($file) && is_scalar($file[$k] ?? null) ? mb_substr((string) $file[$k], 0, $max) : '';
            $files[] = '- ' . $part('name', 60) . ' (' . $part('kind', 10) . ', ' . ($part('role', 20) ? 'marcado como ' . $part('role', 20) : 'sin marcar') . ')' . ($part('description', 300) ? ': ' . $part('description', 300) : ', sin descripción') . ($part('seen', 200) ? '. Se ve: ' . $part('seen', 200) : '');
        }
        $files && $out .= "Recursos de la carpeta elegida:\n" . implode("\n", $files) . "\n";
        if (is_string($input['note'] ?? null) && trim($input['note']) !== '') {
            $out .= 'En pantalla: ' . mb_substr(trim($input['note']), 0, 2500) . "\n";
        }

        $account = Account::current();
        $balance = $account && !$account->isMaster() ? AdBilling::balance($account->userId) : null;

        return $out . match (true) {
            !$account => "La persona todavía no entró a una cuenta.\n",
            $account->isMaster() => "Es administrador del sitio: no paga monedas.\n",
            default => 'La persona entró a su cuenta' . ($balance === null ? '' : " y tiene {$balance} monedas de plata") . ".\n",
        };
    }

    /** Lo que se puede mostrar mientras escribe: sin los datos del final ni una marca a medio llegar. */
    public static function visible(string $text): string
    {
        return rtrim(preg_replace('/\s*<{1,3}[A-Z]*>{0,3}\z/', '', explode('<<<', $text, 2)[0]));
    }

    /** @return array{content:string,title:string,fields:array,options:string[]} */
    public static function parse(string $text, array $fields): array
    {
        [$content, $tail] = array_pad(explode('<<<', $text, 2), 2, '');
        $data = null;
        if (preg_match('/\{.*\}/s', $tail, $m)) {
            // Un guion con saltos de línea reales dentro de las comillas no es JSON válido: se corrige.
            $json = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/s', static fn ($s) => str_replace(["\r", "\n", "\t"], ['', '\n', ' '], $s[0]), $m[0]);
            $data = json_decode((string) $json, true);
        }
        $data = is_array($data) ? $data : [];
        $options = array_filter(array_map(static fn ($o) => is_string($o) ? trim(mb_substr($o, 0, 60)) : '', array_values((array) ($data['opciones'] ?? []))));

        return [
            'content' => self::tidy(trim($content)),
            'title'   => is_string($data['titulo'] ?? null) ? mb_substr(trim($data['titulo']), 0, 80) : '',
            'fields'  => Form::accept($data['campos'] ?? [], $fields),
            'options' => array_slice(array_values(array_unique($options)), 0, 4),
        ];
    }

    /** Un solo bosquejo y siempre en su recuadro: a veces lo escribe suelto, o suelto y otra vez en el recuadro. */
    protected static function tidy(string $content): string
    {
        $loose = static fn ($line) => preg_match('/^\s*(#{1,5}\s|\d+[.)]\s|[-*•]\s|\*\*Necesitas)/u', $line);
        $before = preg_split('/^\s*:::\s*bosquejo/mi', $content, 2);
        if (!str_contains($before[0], 'Se ve:')) {
            return $content;
        }
        $lines = explode("\n", trim($before[0]));
        if (isset($before[1])) {
            $kept = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", array_filter($lines, static fn ($l) => !$loose($l)))));

            return trim($kept . "\n\n:::bosquejo" . $before[1]);
        }
        $marks = array_keys(array_filter($lines, $loose));
        array_splice($lines, end($marks) + 1, 0, [':::']);
        array_splice($lines, $marks[0], 0, [':::bosquejo']);

        return implode("\n", $lines);
    }

    /** Su mensaje anterior como lo escribió, para que mantenga el formato. */
    protected static function pack(array $m): string
    {
        return $m['content'] . "\n" . self::MARK . "\n" . json_encode([
            'titulo' => '', 'campos' => (object) array_column((array) ($m['fields'] ?? []), 'value', 'key'), 'opciones' => $m['options'] ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Los proyectos sin cuenta se borran a los 30 días sin uso. */
    public static function purge(): int
    {
        return MiaSession::where('owner', 'like', 'guest:%')->where('updated_at', '<', now()->subDays(30))->delete();
    }
}
