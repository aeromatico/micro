<?php namespace Aero\Help\Classes;

use Aero\Help\Models\SearchLog;
use Aero\Help\Models\Topic;
use Illuminate\Support\Str;

/**
 * Búsqueda sin IA sobre temas, artículos y guías de la plataforma. Puntúa por
 * dónde cae cada palabra (título > palabras clave > resumen > contenido).
 * Toda búsqueda queda registrada: las de cero resultados son el backlog.
 */
class Search
{
    protected const STOP = [
        'como', 'para', 'que', 'una', 'uno', 'por', 'con', 'los', 'las', 'del', 'mis', 'mas', 'sus', 'esta', 'este',
        'puedo', 'quiero', 'necesito', 'hacer', 'donde', 'cual', 'cuando', 'tengo', 'ayuda', 'favor', 'hola',
    ];

    /** Cómo lo dice la gente => cómo lo dice la documentación. */
    protected const SYNONYMS = [
        'invit' => ['equipo', 'usuario'], 'colaborador' => ['equipo', 'usuario'], 'emplead' => ['equipo', 'usuario'],
        'banc' => ['cuenta', 'bancaria'], 'cobr' => ['qr', 'pago'], 'descarg' => ['instalar'], 'celular' => ['app', 'chat'], 'pwa' => ['app', 'chat'],
        'robot' => ['chatbot', 'bot'], 'automatiz' => ['workflow'], 'flujo' => ['workflow'], 'agente' => ['workspace', 'agente'],
        'foto' => ['imagen'], 'web' => ['sitio', 'pagina'], 'portada' => ['inicio', 'sitio'], 'factur' => ['facturacion'], 'saldo' => ['credito'],
    ];

    /** @return array<int, string> palabras de la búsqueda, reducidas a su raíz («cuentas» y «cuenta» son lo mismo) */
    public static function tokens(string $query): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn ($w) => (strlen($w) >= 3 || in_array($w, ['qr', 'ia'], true)) && !in_array($w, self::STOP, true));

        return array_values(array_unique(array_map([self::class, 'stem'], $words)));
    }

    protected static function stem(string $word): string
    {
        if (strlen($word) < 5) {
            return $word;
        }

        return preg_replace('/(?:aciones|acion|ando|iendo|arlo|arla|arme|ar|er|ir|es|os|as|s|o|a|e)$/', '', $word) ?: $word;
    }

    /**
     * Cada palabra vale más cuanto menos se repite en toda la ayuda (así «chatbot» pesa y
     * «crear» casi nada), y se premia el resultado que cubre toda la pregunta.
     *
     * @return array<int, array{kind: string, id: int, title: string, summary: ?string, score: float}>
     */
    public static function run(string $query, int $limit = 6): array
    {
        $tokens = self::tokens($query);
        if (!$tokens) {
            return [];
        }

        $terms = array_fill_keys($tokens, 1.0);
        foreach ($tokens as $t) {
            foreach (self::SYNONYMS as $root => $also) {
                if (str_starts_with($t, $root) || str_starts_with($root, $t)) {
                    foreach ($also as $word) {
                        $terms += [self::stem($word) => 0.6];
                    }
                }
            }
        }

        $entries = self::index();
        $weights = [];
        foreach ($terms as $t => $base) {
            $seen = count(array_filter($entries, fn ($e) => self::has($e['all'], (string) $t)));
            $weights[$t] = $seen ? $base * log(1 + count($entries) / $seen) : 0;
        }

        $hits = [];
        foreach ($entries as $e) {
            $score = 0;
            $covered = 0;
            foreach ($weights as $t => $w) {
                $t = (string) $t;
                if (!$w || !self::has($e['all'], $t)) {
                    continue;
                }
                $score += $w * (0.6 + (self::has($e['title'], $t) ? 3 : 0) + (self::has($e['extra'], $t) ? 1.2 : 0) + min(1.2, 0.12 * substr_count($e['all'], ' ' . $t)));
                $covered += in_array($t, $tokens, true) ? 1 : 0;
            }
            if ($score > 0) {
                $hits[] = ['kind' => $e['kind'], 'id' => $e['id'], 'title' => $e['name'], 'summary' => $e['summary'], 'score' => round($score * (0.5 + $covered / count($tokens)), 2)];
            }
        }

        usort($hits, fn ($a, $b) => $b['score'] <=> $a['score']);
        $best = $hits[0]['score'] ?? 0;

        // Lo que queda muy por debajo del mejor solo es ruido.
        return array_slice(array_filter($hits, fn ($h) => $h['score'] >= $best * 0.3), 0, $limit);
    }

    /** ¿Está la raíz al comienzo de alguna palabra del texto (ya sin acentos)? */
    protected static function has(string $haystack, string $stem): bool
    {
        return str_contains($haystack, ' ' . $stem);
    }

    /** Todo lo publicado, listo para buscar. */
    protected static function index(): array
    {
        $fold = fn (?string $s) => ' ' . trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii(strip_tags((string) $s)))));
        $entry = fn (string $kind, $id, ?string $title, ?string $summary, string $extra, string $body) => [
            'kind' => $kind, 'id' => (int) $id, 'name' => (string) $title, 'summary' => $summary,
            'title' => $fold($title), 'extra' => $fold($extra), 'all' => $fold($title . ' ' . $extra . ' ' . $body),
        ];
        $entries = [];

        foreach (Topic::published()->get() as $t) {
            $entries[] = $entry('topic', $t->id, $t->title, $t->summary, $t->keywords . ' ' . $t->summary, '');
        }

        if (Integrations::docs()) {
            foreach (\Aero\Docs\Models\Article::platform()->published()->get(['id', 'title', 'slug', 'excerpt', 'content']) as $a) {
                // El identificador lleva el módulo («chatbots-bots»): «Bots» a secas no diría de qué es.
                $entries[] = $entry('doc', $a->id, $a->title, $a->excerpt, str_replace('-', ' ', (string) $a->slug), (string) $a->content);
            }
            foreach (\Aero\Docs\Models\Guide::platform()->published()->get(['id', 'title', 'slug']) as $g) {
                $entries[] = $entry('guide', $g->id, $g->title, 'Guía interactiva', str_replace('-', ' ', (string) $g->slug), '');
            }
        }

        return $entries;
    }

    public static function log(string $query, int $results, ?string $area): void
    {
        try {
            SearchLog::create([
                'tenant_id'  => CurrentTenant::id(),
                'user_id'    => \BackendAuth::getUser()?->id,
                'query'      => mb_substr(trim($query), 0, 255),
                'area'       => $area ? mb_substr($area, 0, 150) : null,
                'results'    => min($results, 65535),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Aero.Help: no se pudo registrar la búsqueda: ' . $e->getMessage());
        }

        if ($results === 0) {
            \Event::fire('aero.help.gapFound', [$query, $area]);
        }
    }
}
