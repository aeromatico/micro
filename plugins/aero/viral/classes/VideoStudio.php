<?php namespace Aero\Viral\Classes;

use Aero\Viral\Jobs\GenerateCharacterVideo;
use Aero\Viral\Models\Character;
use Aero\Viral\Models\CharacterVideo;
use ApplicationException;
use Cache;
use Illuminate\Support\Str;
use Media\Classes\MediaLibrary;
use RuntimeException;

/**
 * Genera videos de los personajes IA: HeyGen anima el avatar; la voz es la
 * predeterminada del avatar o una de ElevenLabs. Las llaves son las de
 * Aero.Producer (dependencia blanda).
 */
class VideoStudio
{
    public const MAX_SCRIPT = 1500;
    public const MAX_SAMPLE = 250;
    public const RATIOS = ['9:16', '1:1', '4:5', '16:9'];
    public const RESOLUTIONS = ['720p', '1080p'];

    public static function heygen(): ?object
    {
        return class_exists(\Aero\Producer\Classes\HeyGen::class) ? \Aero\Producer\Classes\HeyGen::platform() : null;
    }

    public static function eleven(): ?object
    {
        return class_exists(\Aero\Producer\Classes\ElevenLabs::class) ? \Aero\Producer\Classes\ElevenLabs::platform() : null;
    }

    /** Voces de ElevenLabs disponibles; lista vacía si no hay llave o no responde. */
    public static function voices(): array
    {
        $cached = Cache::get('aero.viral.elevenVoices');
        if ($cached !== null) {
            return $cached;
        }

        try {
            $voices = self::eleven()?->voices() ?? [];
        } catch (\Throwable $e) {
            \Log::warning('Viral: no se pudieron leer las voces de ElevenLabs: ' . $e->getMessage());

            return [];
        }

        $voices = collect($voices)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $voices && Cache::put('aero.viral.elevenVoices', $voices, 600);

        return $voices;
    }

    /** Audio para escuchar una voz antes de generar: URL de muestra o mp3 en data URI. */
    public static function sample(Character $character, ?string $voiceId, string $text): string
    {
        if ($voiceId) {
            self::assertVoice($voiceId);
            $text = trim($text) ?: "Hola, soy {$character->name} y puedo presentar tu marca.";

            return 'data:audio/mpeg;base64,' . base64_encode(self::eleven()->speak($voiceId, mb_substr($text, 0, self::MAX_SAMPLE)));
        }

        $heygen = self::heygen() ?? throw new ApplicationException('Falta la llave de HeyGen para escuchar la voz del personaje.');
        if (!$character->heygen_voice_id) {
            throw new ApplicationException('Este personaje aún no tiene voz de HeyGen vinculada.');
        }

        return $heygen->voice($character->heygen_voice_id)['preview_audio_url']
            ?? throw new ApplicationException('HeyGen no ofrece muestra de esta voz.');
    }

    /** Valida, registra el pedido y lo manda a la cola. */
    public static function request(Character $character, int $userId, array $input): CharacterVideo
    {
        $script = trim((string) ($input['script'] ?? ''));
        if ($script === '') {
            throw new ApplicationException('Escribe el guion del video.');
        }
        if (mb_strlen($script) > self::MAX_SCRIPT) {
            throw new ApplicationException('El guion admite hasta ' . self::MAX_SCRIPT . ' caracteres.');
        }
        if (!self::heygen()) {
            throw new ApplicationException('Falta la llave de HeyGen en Productor → Llaves de proveedores.');
        }
        if (!$character->heygen_avatar_id) {
            throw new ApplicationException('Este personaje no está vinculado a un avatar de HeyGen. Vincúlalo en Viral → Personajes IA.');
        }

        $voiceId = trim((string) ($input['voice'] ?? '')) ?: null;
        $voiceId && self::assertVoice($voiceId);

        $motion = mb_substr(trim((string) ($input['motion_prompt'] ?? '')), 0, 500);
        if ($motion !== '' && $character->heygen_avatar_type !== 'photo_avatar') {
            throw new ApplicationException('El avatar de este personaje no admite describir el movimiento. Deja ese campo vacío.');
        }

        if (CharacterVideo::where('character_id', $character->id)->whereIn('status', ['queued', 'producing'])
            ->where('created_at', '>', now()->subMinutes(40))->exists()) {
            throw new ApplicationException('Ya hay un video de este personaje en producción. Espera a que termine.');
        }

        $color = (string) ($input['background_color'] ?? '');
        $video = CharacterVideo::create([
            'character_id' => $character->id,
            'requested_by' => $userId,
            'script'       => $script,
            'voice_id'     => $voiceId,
            'options'      => [
                'aspect_ratio'  => in_array($input['aspect_ratio'] ?? '', self::RATIOS, true) ? $input['aspect_ratio'] : '9:16',
                'resolution'    => in_array($input['resolution'] ?? '', self::RESOLUTIONS, true) ? $input['resolution'] : '720p',
                'background'    => ($input['background'] ?? '') === 'color' && preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null,
                'motion_prompt' => $motion ?: null,
                'captions'      => !empty($input['captions']),
            ],
        ]);

        GenerateCharacterVideo::dispatch($video->id);

        return $video;
    }

    /** Envía el pedido a HeyGen (una sola vez: con provider_ref ya no se vuelve a enviar). */
    public static function submit(CharacterVideo $video): void
    {
        $heygen = self::heygen() ?? throw new RuntimeException('Falta la llave de HeyGen.');
        $character = $video->character ?? throw new RuntimeException('El personaje ya no existe.');
        $options = (array) $video->options;

        $body = [
            'type'         => 'avatar',
            'avatar_id'    => $character->heygen_avatar_id,
            'aspect_ratio' => $options['aspect_ratio'],
            'resolution'   => $options['resolution'],
            'title'        => "viral {$character->name} #{$video->id}",
        ];
        if (!empty($options['background'])) {
            $body['background'] = ['type' => 'color', 'value' => $options['background']];
        }
        if (!empty($options['motion_prompt'])) {
            $body['motion_prompt'] = $options['motion_prompt'];
        }
        if (!empty($options['captions'])) {
            $body['caption'] = ['file_format' => 'srt', 'style' => 'default'];
        }

        if ($video->voice_id) {
            $eleven = self::eleven() ?? throw new RuntimeException('Falta la llave de ElevenLabs.');
            $tmp = tempnam(sys_get_temp_dir(), 'viral');
            $mp3 = $tmp . '.mp3';
            try {
                file_put_contents($mp3, $eleven->speak($video->voice_id, $video->script));
                $body['audio_asset_id'] = $heygen->upload($mp3, 'audio/mpeg');
            } finally {
                @unlink($mp3);
                @unlink($tmp);
            }
        } else {
            // Sin voice_id HeyGen usa la voz predeterminada del avatar.
            $body['script'] = $video->script;
        }

        $video->provider_ref = $heygen->createVideo($body, 'viral-' . $video->uuid);
        $video->status = 'producing';
        $video->save();
    }

    /** true = terminó (listo o fallido). */
    public static function poll(CharacterVideo $video): bool
    {
        $heygen = self::heygen() ?? throw new RuntimeException('Falta la llave de HeyGen.');
        $data = $heygen->video($video->provider_ref);

        if (($data['status'] ?? '') === 'failed') {
            self::fail($video, (string) ($data['failure_message'] ?? 'HeyGen no pudo producir el video.'));

            return true;
        }
        if (($data['status'] ?? '') !== 'completed') {
            return false;
        }

        $url = (!empty($video->options['captions']) ? ($data['captioned_video_url'] ?? null) : null) ?: $data['video_url'];
        $path = 'viral/videos/' . Str::uuid() . '.mp4';
        MediaLibrary::instance()->put($path, $heygen->download($url));
        $video->output_path = $path;
        $video->status = 'ready';
        $video->error_message = null;
        $video->save();

        return true;
    }

    public static function fail(CharacterVideo $video, string $message): void
    {
        $video->status = 'failed';
        $video->error_message = mb_substr($message, 0, 400);
        $video->save();
    }

    /** Estado para el formulario; la URL va sin dominio. */
    public static function present(CharacterVideo $video): array
    {
        $url = $video->output_path ? MediaLibrary::url($video->output_path) : null;

        return [
            'id'     => $video->id,
            'status' => $video->status,
            'url'    => $url ? (parse_url($url, PHP_URL_PATH) ?: $url) : null,
            'error'  => $video->error_message,
            'date'   => $video->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
            'excerpt' => Str::limit($video->script, 60),
        ];
    }

    /** Looks propios de HeyGen (caché 5 min). */
    public static function looks(bool $fresh = false): array
    {
        $fresh && Cache::forget('aero.viral.heygenLooks');
        $cached = Cache::get('aero.viral.heygenLooks');
        if ($cached !== null) {
            return $cached;
        }

        $looks = self::heygen()?->looks() ?? [];
        $looks && Cache::put('aero.viral.heygenLooks', $looks, 300);

        return $looks;
    }

    /** Copia al personaje el avatar elegido y su voz predeterminada. */
    public static function applyLook(Character $character, array $look): void
    {
        $character->heygen_avatar_id = $look['id'];
        $character->heygen_avatar_type = $look['avatar_type'] ?? null;
        $character->heygen_voice_id = $look['default_voice_id'] ?? null;
    }

    /**
     * Vincula por nombre los personajes sin avatar. Solo cuando hay un único
     * look que coincide: con varios se elige a mano.
     *
     * @return array{linked: string[], pending: string[]}
     */
    public static function linkByName(array $looks): array
    {
        $result = ['linked' => [], 'pending' => []];
        foreach (Character::whereNull('heygen_avatar_id')->get() as $character) {
            $name = Str::lower(Str::ascii($character->name));
            $found = array_values(array_filter($looks, fn ($l) => preg_match('/\b' . preg_quote($name, '/') . '\b/', Str::lower(Str::ascii((string) ($l['name'] ?? ''))))));
            if (count($found) !== 1) {
                $result['pending'][] = $character->name;
                continue;
            }
            self::applyLook($character, $found[0]);
            $character->save();
            $result['linked'][] = $character->name;
        }

        return $result;
    }

    protected static function assertVoice(string $voiceId): void
    {
        if (!in_array($voiceId, array_column(self::voices(), 'id'), true)) {
            throw new ApplicationException('Esa voz no está disponible en ElevenLabs.');
        }
    }
}
