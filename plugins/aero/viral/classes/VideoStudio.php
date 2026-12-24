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
    public static function sample(Character $character, ?string $voiceId, string $text, ?string $lookId = null): string
    {
        if ($voiceId) {
            self::assertVoice($voiceId);
            $text = trim($text) ?: "Hola, soy {$character->name} y puedo presentar tu marca.";

            return 'data:audio/mpeg;base64,' . base64_encode(self::eleven()->speak($voiceId, mb_substr($text, 0, self::MAX_SAMPLE)));
        }

        $heygen = self::heygen() ?? throw new ApplicationException('Falta la llave de HeyGen para escuchar la voz del personaje.');
        $defaultVoice = self::defaultVoice($character, self::selectedLook($character, $lookId));
        if (!$defaultVoice) {
            throw new ApplicationException('Este personaje aún no tiene voz de HeyGen vinculada.');
        }

        return $heygen->voice($defaultVoice)['preview_audio_url']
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
        if (!($heygen = self::heygen())) {
            throw new ApplicationException('Falta la llave de HeyGen en Productor → Llaves de proveedores.');
        }
        if (!$character->heygen_group_id) {
            throw new ApplicationException('Este personaje no tiene un avatar de HeyGen. Elígelo en Viral → Personajes IA.');
        }

        $voiceId = trim((string) ($input['voice'] ?? '')) ?: null;
        $voiceId && self::assertVoice($voiceId);

        $look = self::selectedLook($character, trim((string) ($input['look_id'] ?? '')) ?: null);
        $motion = mb_substr(trim((string) ($input['motion_prompt'] ?? '')), 0, 500);
        if ($motion !== '' && ($look['avatar_type'] ?? '') !== 'photo_avatar') {
            throw new ApplicationException('El avatar de este personaje no admite describir el movimiento. Deja ese campo vacío.');
        }

        if (CharacterVideo::where('character_id', $character->id)->whereIn('status', ['queued', 'producing'])
            ->where('created_at', '>', now()->subMinutes(40))->exists()) {
            throw new ApplicationException('Ya hay un video de este personaje en producción. Espera a que termine.');
        }

        $color = (string) ($input['background_color'] ?? '');
        $backgroundAsset = null;
        if (($input['background'] ?? '') === 'image') {
            $file = $input['background_image'] ?? null;
            if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid() || $file->getSize() > 10 * 1024 * 1024) {
                throw new ApplicationException('Elige una imagen JPG o PNG de hasta 10 MB.');
            }
            $image = @getimagesize($file->getRealPath());
            if (!$image || !in_array($image['mime'], ['image/jpeg', 'image/png'], true) || $image[0] >= 2048 || $image[1] >= 2048) {
                throw new ApplicationException('La imagen debe ser JPG o PNG y medir menos de 2048 píxeles por lado.');
            }
            $backgroundAsset = $heygen->upload($file->getRealPath(), $image['mime'], $image['mime'] === 'image/png' ? 'fondo.png' : 'fondo.jpg');
        }
        $video = CharacterVideo::create([
            'character_id' => $character->id,
            'requested_by' => $userId,
            'script'       => $script,
            'voice_id'     => $voiceId,
            'options'      => [
                'aspect_ratio'  => in_array($input['aspect_ratio'] ?? '', self::RATIOS, true) ? $input['aspect_ratio'] : '9:16',
                'resolution'    => in_array($input['resolution'] ?? '', self::RESOLUTIONS, true) ? $input['resolution'] : '720p',
                'background'    => ($input['background'] ?? '') === 'color' && preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null,
                'background_asset' => $backgroundAsset,
                'motion_prompt' => $motion ?: null,
                'captions'      => !empty($input['captions']),
                'look_id'       => $look['id'],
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
            'avatar_id'    => $options['look_id'] ?? throw new RuntimeException('El video no tiene un look elegido.'),
            'aspect_ratio' => $options['aspect_ratio'],
            'resolution'   => $options['resolution'],
            'title'        => "viral {$character->name} #{$video->id}",
        ];
        if (!empty($options['background_asset'])) {
            $body['background'] = ['type' => 'image', 'asset_id' => $options['background_asset']];
            $body['remove_background'] = true;
        } elseif (!empty($options['background'])) {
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

    /** Avatares propios de HeyGen. Con $fresh se consulta ya y los errores suben. */
    public static function avatars(bool $fresh = false): array
    {
        return self::remote('aero.viral.heygenAvatars', fn ($heygen) => $heygen->avatars(), $fresh);
    }

    /** Looks propios de HeyGen. */
    public static function looks(bool $fresh = false): array
    {
        return self::remote('aero.viral.heygenLooks', fn ($heygen) => $heygen->looks(), $fresh);
    }

    public static function avatar(?string $groupId): ?array
    {
        return $groupId ? collect(self::avatars())->firstWhere('id', $groupId) : null;
    }

    /** Caché de 10 min; si HeyGen falla se usa la última respuesta buena para no vaciar el sitio. */
    protected static function remote(string $key, callable $fetch, bool $fresh): array
    {
        if (!$fresh && ($cached = Cache::get($key)) !== null) {
            return $cached;
        }
        if (!($heygen = self::heygen())) {
            return [];
        }

        try {
            $data = $fetch($heygen);
        } catch (\Throwable $e) {
            if ($fresh) {
                throw $e;
            }
            \Log::warning('Viral: HeyGen no respondió: ' . $e->getMessage());
            $last = Cache::get($key . '.last', []);
            Cache::put($key, $last, 60);

            return $last;
        }

        Cache::put($key, $data, 600);
        Cache::forever($key . '.last', $data);

        return $data;
    }

    /** Looks listos del avatar del personaje. */
    public static function characterLooks(Character $character, array $looks): array
    {
        if (!$character->heygen_group_id) {
            return [];
        }

        return array_values(array_filter($looks, static fn ($look) => ($look['group_id'] ?? null) === $character->heygen_group_id
            && !empty($look['id']) && ($look['status'] ?? 'completed') === 'completed'));
    }

    /** El look pedido (solo si es de este personaje) o, sin pedir ninguno, el primero. */
    public static function selectedLook(Character $character, ?string $lookId): array
    {
        foreach (self::characterLooks($character, self::looks()) as $look) {
            if (!$lookId || $look['id'] === $lookId) {
                return $look;
            }
        }
        throw new ApplicationException($lookId
            ? 'El look elegido no está disponible para este personaje. Actualiza la página.'
            : 'No se pudieron consultar los outfits de este personaje. Inténtalo de nuevo.');
    }

    public static function defaultVoice(Character $character, array $look): ?string
    {
        return ($look['default_voice_id'] ?? null) ?: (self::avatar($character->heygen_group_id)['default_voice_id'] ?? null);
    }

    /**
     * Asigna por nombre los personajes sin avatar. Solo cuando hay un único
     * avatar que coincide y está libre: si no, se elige a mano.
     *
     * @return array{linked: string[], pending: string[]}
     */
    public static function linkByName(array $avatars): array
    {
        $result = ['linked' => [], 'pending' => []];
        $used = Character::whereNotNull('heygen_group_id')->pluck('heygen_group_id')->all();
        foreach (Character::whereNull('heygen_group_id')->get() as $character) {
            $name = Str::lower(Str::ascii($character->name));
            $found = array_values(array_filter($avatars, fn ($a) => !in_array($a['id'], $used, true)
                && preg_match('/\b' . preg_quote($name, '/') . '\b/', Str::lower(Str::ascii((string) ($a['name'] ?? ''))))));
            if (count($found) !== 1) {
                $result['pending'][] = $character->name;
                continue;
            }
            $used[] = $character->heygen_group_id = $found[0]['id'];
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
