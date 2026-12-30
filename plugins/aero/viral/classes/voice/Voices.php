<?php namespace Aero\Viral\Classes\Voice;

use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\ProviderKey;
use Aero\Viral\Models\Voice;
use ApplicationException;
use Illuminate\Support\Facades\Http;
use Media\Classes\MediaLibrary;
use RuntimeException;

/**
 * Catálogo de Voces IA: las voces latinas en español de la cuenta de ElevenLabs
 * más las de Fish Audio que el administrador elige como nativas o de personaje.
 */
class Voices
{
    protected const FISH = 'https://api.fish.audio';

    /** @return array<array{id:string,name:string,kind:string,gender:?string,description:?string,preview_url:?string}> */
    public static function catalog(bool $admin = false): array
    {
        $genders = ['male' => 'Hombre', 'female' => 'Mujer'];
        $voices = Voice::orderBy('name')->get()->map(fn ($v) => [
            'id' => 'fish:' . $v->external_id, 'name' => $v->name, 'kind' => $v->kind,
            'gender' => $genders[$v->gender] ?? null, 'description' => $v->description,
            'preview_url' => $v->preview_path ? MediaLibrary::url($v->preview_path) : null,
        ])->all();

        foreach (VideoStudio::voices() as $v) {
            // El público no ve las voces clonadas.
            if (!self::isLatin($v) || (!$admin && ($v['category'] ?? null) === 'cloned')) {
                continue;
            }
            $voices[] = [
                'id' => $v['id'], 'name' => $v['name'], 'kind' => 'native', 'gender' => $genders[$v['gender'] ?? ''] ?? null,
                'description' => null, 'preview_url' => $v['preview_url'] ?? null,
            ];
        }

        return $voices;
    }

    public static function isLatin(array $voice): bool
    {
        return ($voice['language'] ?? null) === 'es' && !str_contains((string) ($voice['accent'] ?? ''), 'peninsular');
    }

    public static function find(string $id, bool $admin = false): ?array
    {
        foreach (self::catalog($admin) as $voice) {
            if ($voice['id'] === $id) {
                return $voice;
            }
        }

        return null;
    }

    /** Buscador de Fish Audio para el administrador. */
    public static function searchFish(string $query, int $page = 1): array
    {
        $response = self::fish()->get(self::FISH . '/model', array_filter([
            'title' => $query, 'language' => 'es', 'sort_by' => 'task_count', 'page_size' => 12, 'page_number' => max(1, $page),
        ]));
        if ($response->failed()) {
            throw new ApplicationException('Fish Audio respondió ' . $response->status() . '.');
        }
        $added = Voice::pluck('kind', 'external_id');

        return [
            'total' => (int) $response->json('total'),
            'items' => collect($response->json('items', []))->map(fn ($m) => [
                'id'          => $m['_id'],
                'name'        => $m['title'],
                'description' => mb_substr((string) ($m['description'] ?? ''), 0, 200),
                'author'      => $m['author']['nickname'] ?? null,
                'uses'        => (int) ($m['task_count'] ?? 0),
                'sample'      => $m['samples'][0]['audio'] ?? null,
                'added'       => $added[$m['_id']] ?? null,
            ])->all(),
        ];
    }

    /** Agrega (o actualiza) una voz de Fish por su ID o el enlace de fish.audio. */
    public static function addFish(string $reference, string $kind, string $name = ''): Voice
    {
        if (!preg_match('/[a-f0-9]{32}/', $reference, $m)) {
            throw new ApplicationException('Pega el ID o el enlace de una voz de Fish Audio.');
        }
        if (!isset(Voice::KINDS[$kind])) {
            throw new ApplicationException('Elige si es una voz nativa o de personaje.');
        }
        $response = self::fish()->get(self::FISH . '/model/' . $m[0]);
        if ($response->failed()) {
            throw new ApplicationException('Esa voz no existe en Fish Audio o no es pública.');
        }
        $data = $response->json();
        $voice = Voice::firstOrNew(['external_id' => $m[0]]);
        $voice->kind = $kind;
        $voice->name = mb_substr(trim($name) ?: ($voice->name ?: (string) $data['title']), 0, 80);
        $voice->gender = current(array_intersect(['male', 'female'], (array) ($data['tags'] ?? []))) ?: null;
        $voice->description = mb_substr((string) ($data['description'] ?? ''), 0, 300) ?: null;
        // La muestra se copia: así el público la escucha sin depender de los enlaces de Fish.
        $sample = $data['samples'][0]['audio'] ?? null;
        if (!$voice->preview_path && $sample && str_starts_with($sample, 'https://')) {
            // Su almacén anuncia una codificación que cURL no conoce: se toman los bytes tal cual.
            $audio = Http::timeout(30)->withOptions(['decode_content' => false])->get($sample);
            if ($audio->successful() && strlen($audio->body()) < 5 * 1024 * 1024) {
                $voice->preview_path = 'viral/voces/muestras/' . $m[0] . '.mp3';
                MediaLibrary::instance()->put($voice->preview_path, $audio->body());
            }
        }
        $voice->save();

        return $voice;
    }

    public static function removeFish(string $externalId): void
    {
        $voice = Voice::where('external_id', $externalId)->first() ?? throw new ApplicationException('Esa voz ya no está.');
        $voice->preview_path && MediaLibrary::instance()->deleteFiles([$voice->preview_path]);
        $voice->delete();
    }

    /**
     * Sintetiza el texto y deja el mp3 en $target.
     * $options son los controles del formulario; solo se manda lo que el modelo de esa voz respeta.
     */
    public static function synthesize(string $voiceId, string $text, string $target, array $options = []): void
    {
        $number = static fn (string $key, float $default, float $min = 0, float $max = 1) =>
            is_numeric($options[$key] ?? null) ? round(max($min, min($max, (float) $options[$key])), 2) : $default;

        if (str_starts_with($voiceId, 'fish:')) {
            $body = [
                'text' => $text, 'reference_id' => substr($voiceId, 5), 'format' => 'mp3', 'mp3_bitrate' => 128,
                'temperature' => $number('expression', 0.7), 'top_p' => $number('variety', 0.7),
            ];
            if (self::fishHasProsody()) {
                $body['prosody'] = ['speed' => $number('speed', 1, 0.5, 2), 'volume' => $number('volume', 0, -10, 10)];
            }
            $response = self::fish()->timeout(180)->withHeaders(['model' => self::fishModel()])->post(self::FISH . '/v1/tts', $body);
            if ($response->failed()) {
                throw new RuntimeException($response->json('message') ?? ('Fish Audio respondió ' . $response->status() . '.'));
            }
            file_put_contents($target, $response->body());

            return;
        }

        $eleven = VideoStudio::eleven() ?? throw new RuntimeException('Falta la llave de ElevenLabs.');
        // Comprobado en la API: v4 entiende las etiquetas de emoción pero ignora velocidad y estilo;
        // multilingual_v2 respeta ambos y leería las etiquetas en voz alta.
        $classic = ($options['engine'] ?? '') === 'classic';
        $settings = ['stability' => round(1 - $number('expression', 0.5), 2)];
        if ($classic) {
            $text = trim(preg_replace(['/\[[^\[\]]{1,40}\]/u', '/[ \t]{2,}/'], ['', ' '], $text));
            if ($text === '') {
                throw new RuntimeException('El texto solo tiene etiquetas.');
            }
            $settings += [
                'style' => $number('style', 0), 'speed' => $number('speed', 1, 0.7, 1.2),
                'similarity_boost' => $number('similarity', 0.75), 'use_speaker_boost' => !empty($options['boost']),
            ];
        }
        file_put_contents($target, $eleven->speak($voiceId, $text, $classic ? 'eleven_multilingual_v2' : 'eleven_v4', $settings));
    }

    public static function fishModel(): string
    {
        return (string) config('aero.viral::fish_model', 's3-pro-free');
    }

    /** Los modelos gratuitos de Fish rechazan velocidad y volumen. */
    public static function fishHasProsody(): bool
    {
        return !str_ends_with(self::fishModel(), '-free');
    }

    protected static function fish()
    {
        $key = ProviderKey::active('fish') ?? throw new ApplicationException('Falta la llave de Fish Audio en Llaves de proveedores.');

        return Http::timeout(30)->withToken($key);
    }
}
