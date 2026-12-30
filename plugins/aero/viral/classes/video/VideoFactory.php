<?php namespace Aero\Viral\Classes\Video;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\VideoPreset;
use ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Media\Classes\MediaLibrary;
use RuntimeException;

/** Videos IA: valida el pedido y lo produce (voz → guion gráfico → render). */
class VideoFactory
{
    public const MAX_SCRIPT = 1500;
    public const MAX_RESOURCES = 16;
    // El servidor admite 50 MB por envío.
    public const MAX_TOTAL_MB = 45;
    public const RESOURCE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime', 'video/webm'];
    public const AUDIO_TYPES = ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/x-m4a'];
    public const EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a',
    ];
    public const MAX_PENDING = 3;
    /** Voz de ElevenLabs (id) o de Fish Audio (fish:<id>). */
    public const VOICE = '/^(fish:[a-f0-9]{32}|[A-Za-z0-9]{10,40})$/';

    public static function workPath(AiVideo $video): string
    {
        return storage_path('app/viral-videos/jobs/' . $video->uuid);
    }

    /** Música del generador propio (engine/music.py): se crea a la medida de cada video. */
    public const GENERATED = ['gen:calma', 'gen:alegre', 'gen:suspenso', 'gen:energia', 'gen:8bit', 'gen:marcha', 'gen:marcha8'];

    /** Pistas disponibles: las generadas y los archivos de media/audio-backgrounds. */
    public static function music(): array
    {
        return [...self::GENERATED, ...array_values(array_map('basename', array_filter(
            File::glob(storage_path('app/media/audio-backgrounds/*')),
            static fn ($f) => preg_match('/\.(mp3|wav|m4a)$/i', $f)
        )))];
    }

    /**
     * $admin: ve completa la plantilla (recursos y guion gráfico).
     * $files: resources (imágenes y videos), descriptions, logo, audio.
     */
    public static function request(int $userId, array $input, array $files = [], bool $admin = true): AiVideo
    {
        $preset = !empty($input['preset']) ? VideoPreset::find((int) $input['preset']) : null;
        $base = (array) ($preset?->config ?? []);

        // Carpeta de la biblioteca: aporta recursos, logo y audio (lo subido aparte manda).
        $library = !empty($input['folder']);
        if ($library) {
            $from = Library::forVideo(new Account($admin ? 'admin' : 'user', $userId), $input['folder']);
            if (empty($files['resources'])) {
                $files['resources'] = $from['resources'];
                $input['descriptions'] = $from['descriptions'];
            }
            $files['logo'] ??= $from['logo'];
            $files['audio'] ??= $from['audio'];
        }

        $script = trim(str_replace("\r", '', (string) ($input['script'] ?? '')));
        if (mb_strlen($script) < 20 || mb_strlen($script) > self::MAX_SCRIPT) {
            throw new ApplicationException('El guion debe tener entre 20 y ' . self::MAX_SCRIPT . ' caracteres.');
        }
        $brand = [
            'name'   => trim(mb_substr((string) ($input['brand_name'] ?? ''), 0, 14)),
            'say'    => trim(mb_substr((string) ($input['brand_say'] ?? ''), 0, 40)),
            'url'    => trim(mb_substr((string) ($input['brand_url'] ?? ''), 0, 34)),
            'accent' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($input['accent'] ?? '')) ? $input['accent'] : '#6ee7b7',
            // La fuente especial de marca se hereda de la plantilla mientras no cambie el nombre.
            'font'   => ($base['brand']['name'] ?? null) === trim((string) ($input['brand_name'] ?? '')) ? ($base['brand']['font'] ?? 'urbanist') : 'urbanist',
        ];
        if ($brand['name'] === '') {
            throw new ApplicationException('Escribe el nombre de la marca.');
        }
        $voice = trim((string) ($input['voice'] ?? ''));
        if (!preg_match(self::VOICE, $voice)) {
            throw new ApplicationException('Elige una voz.');
        }
        // Segunda voz: dice los párrafos que empiezan con «—».
        $voice2 = trim((string) ($input['voice2'] ?? ''));
        if ($voice2 !== '' && !preg_match(self::VOICE, $voice2)) {
            throw new ApplicationException('La voz del personaje no es válida.');
        }
        $look = in_array($base['look'] ?? null, ['lamina', ...Storyboard::LOOKS], true) ? $base['look'] : null;
        if ($look === 'lamina' && empty(array_filter((array) ($files['resources'] ?? []))) && !($preset && $admin && !empty($base['images']))) {
            throw new ApplicationException('Este estilo usa tus ilustraciones: elige una carpeta con las imágenes en orden.');
        }
        $music = (string) ($input['music'] ?? '');
        $music = in_array($music, self::music(), true) ? $music : null;

        $resources = array_filter((array) ($files['resources'] ?? []));
        if (count($resources) > self::MAX_RESOURCES) {
            throw new ApplicationException('Puedes subir hasta ' . self::MAX_RESOURCES . ' recursos.');
        }
        $logo = $files['logo'] ?? null;
        $audio = $files['audio'] ?? null;
        $total = 0;
        $types = [];
        foreach ($resources as $i => $file) {
            $types[$i] = self::check($file, self::RESOURCE_TYPES, $library ? Library::LIMITS['video'] : 40, 'Los recursos deben ser imágenes (JPG, PNG, WebP) o videos (MP4, MOV, WebM).');
            $total += $file->getSize();
        }
        $logoType = $logo ? self::check($logo, array_slice(self::RESOURCE_TYPES, 0, 3), $library ? 8 : 3, 'El logo debe ser PNG, JPG o WebP de hasta 3 MB.') : null;
        $audioType = $audio ? self::check($audio, self::AUDIO_TYPES, 20, 'El audio debe ser MP3, WAV o M4A de hasta 20 MB.') : null;
        $total += ($logo?->getSize() ?? 0) + ($audio?->getSize() ?? 0);
        // Lo de la biblioteca ya está en el servidor: el límite por envío no aplica.
        if (!$library && $total > self::MAX_TOTAL_MB * 1024 * 1024) {
            throw new ApplicationException('En total los archivos no pueden pasar de ' . self::MAX_TOTAL_MB . ' MB.');
        }

        if (AiVideo::where('requester_type', $admin ? 'admin' : 'user')->where('requested_by', $userId)->whereIn('status', ['queued', ...AiVideo::RUNNING])->count() >= self::MAX_PENDING) {
            throw new ApplicationException('Ya tienes ' . self::MAX_PENDING . ' videos en producción. Espera a que terminen.');
        }

        $video = new AiVideo([
            'preset_id'    => $preset?->id,
            'requested_by' => $userId,
            'title'        => $brand['name'] . ' · ' . Str::limit(strtok($script, "\n"), 50),
        ]);
        $video->uuid = (string) Str::uuid();
        $video->requester_type = $admin ? 'admin' : 'user';

        $dir = self::workPath($video) . '/assets/img';
        File::ensureDirectoryExists($dir);
        $images = [];
        if ($resources) {
            $n = 0;
            foreach ($resources as $i => $file) {
                $n++;
                $about = trim(mb_substr((string) ($input['descriptions'][$i] ?? ''), 0, Library::MAX_NOTE))
                    ?: trim(preg_replace('/[^\pL\pN ]+/u', ' ', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)));
                if (str_starts_with($types[$i], 'video/')) {
                    // Se convierte y se mide al producir (el proceso web no ejecuta ffmpeg).
                    File::copy($file->getRealPath(), "{$dir}/video{$n}.orig");
                    $images["video{$n}"] = ['file' => "video{$n}.mp4", 'source' => "video{$n}.orig", 'about' => $about];
                } else {
                    [$w, $h] = getimagesize($file->getRealPath());
                    $name = 'imagen' . $n;
                    $target = $name . '.' . self::EXTENSIONS[$types[$i]];
                    File::copy($file->getRealPath(), "{$dir}/{$target}");
                    $images[$name] = ['file' => $target, 'tall' => $h > $w, 'desc' => 'imagen ' . ($h > $w ? 'vertical' : 'horizontal') . ': ' . $about];
                }
            }
        } elseif ($preset && $admin) {
            File::copyDirectory(VideoPresets::path($preset), $dir);
            $images = (array) ($base['images'] ?? []);
        }

        $layout = (string) ($input['layout'] ?? $base['layout'] ?? '') === 'split' ? 'split' : null;
        if ($layout && !array_filter(array_keys($images), static fn ($n) => str_starts_with($n, 'imagen'))) {
            File::deleteDirectory(self::workPath($video));
            throw new ApplicationException('La pantalla dividida necesita al menos una foto en los recursos.');
        }

        // Logo y audio: el subido ahora o, para el administrador, el que traiga la plantilla.
        $kept = static function (?string $name) use ($admin, $preset, $dir): ?string {
            if (!$name || !$admin || !$preset || !is_file(VideoPresets::path($preset) . '/' . $name)) {
                return null;
            }
            File::copy(VideoPresets::path($preset) . '/' . $name, "{$dir}/{$name}");

            return $name;
        };
        if ($logo) {
            File::copy($logo->getRealPath(), $dir . '/logo.' . self::EXTENSIONS[$logoType]);
            $logoName = 'logo.' . self::EXTENSIONS[$logoType];
        } else {
            $logoName = $kept($base['logo'] ?? null);
        }
        if ($audio) {
            $musicFile = 'musica.' . self::EXTENSIONS[$audioType];
            File::copy($audio->getRealPath(), "{$dir}/{$musicFile}");
        } else {
            $musicFile = $music ? null : $kept($base['music_file'] ?? null);
        }

        $instructions = trim(mb_substr((string) ($input['instructions'] ?? ''), 0, 1000));

        // El guion gráfico aprobado solo sirve si no cambió lo que se dice ni lo que se muestra.
        // (en turbo se diseña de nuevo)
        $same = $admin && $preset && !$resources && \Aero\Viral\Classes\ViralAi::mode($input['mode'] ?? null) === 'normal' && $script === trim($base['script'] ?? '') && $instructions === trim($base['instructions'] ?? '')
            && $brand['name'] === ($base['brand']['name'] ?? '');

        $video->config = [
            'script'       => $script,
            'brand'        => $brand,
            'voice_id'     => $voice,
            'voice2_id'    => $voice2 ?: null,
            'look'         => $look,
            'layout'       => $layout,
            'speed'        => min(1.5, max(0.8, (float) ($base['speed'] ?? 1))),
            'music'        => $audio ? null : $music,
            'music_file'   => $musicFile,
            'sfx'          => isset($input['sfx']) ? (bool) $input['sfx'] : (bool) ($base['sfx'] ?? true),
            'logo'         => $logoName,
            'instructions' => $instructions,
            'mode'         => \Aero\Viral\Classes\ViralAi::mode($input['mode'] ?? null),
            'images'       => $images,
            // El administrador puede traer el suyo (CLI).
            'storyboard'   => $admin && !empty($input['storyboard']) ? $input['storyboard'] : ($same ? ($base['storyboard'] ?? null) : null),
        ];
        // Se cobra al final, cuando el pedido ya es válido; si no se guarda, se devuelve.
        try {
            if (!$admin) {
                $video->credit_tx_id = VideoBilling::charge($userId, $video->uuid);
            }
            $video->save();
        } catch (\Throwable $e) {
            VideoBilling::refund($video);
            File::deleteDirectory(self::workPath($video));
            if (class_exists(\Aero\Credits\Classes\Exceptions\InsufficientCreditsException::class) && $e instanceof \Aero\Credits\Classes\Exceptions\InsufficientCreditsException) {
                throw new ApplicationException('Te falta saldo para este video.');
            }
            throw $e;
        }

        return $video;
    }

    /**
     * Versión nueva de un video con la misma voz (no se paga otra vez): cambia escenas, indicaciones,
     * música, color, cierre o modo. Solo administrador; para cambiar el guion hay que crear otro.
     */
    public static function revise(AiVideo $source, array $changes, int $userId): AiVideo
    {
        $config = (array) $source->config;
        $voice = self::workPath($source) . '/assets/voz.mp3';
        if (empty($config['words']) || !is_file($voice) || in_array($source->status, ['queued', ...AiVideo::RUNNING], true)) {
            throw new ApplicationException('Ese video no tiene una voz terminada que reutilizar.');
        }
        foreach (['brand_say' => 'say', 'brand_url' => 'url', 'accent' => 'accent'] as $input => $key) {
            if (isset($changes[$input])) {
                $config['brand'][$key] = $changes[$input];
            }
        }
        if (isset($changes['music'])) {
            if ($changes['music'] !== '' && !in_array($changes['music'], self::music(), true)) {
                throw new ApplicationException('Esa música no está en la lista.');
            }
            $config['music'] = $changes['music'] ?: null;
            $config['music_file'] = null;
        }
        if (isset($changes['layout'])) {
            $config['layout'] = $changes['layout'] === 'split' ? 'split' : null;
            if ($config['layout'] && !array_filter(array_keys((array) $config['images']), static fn ($n) => str_starts_with($n, 'imagen'))) {
                throw new ApplicationException('La pantalla dividida necesita al menos una foto.');
            }
        }
        if (isset($changes['sfx'])) {
            $config['sfx'] = (bool) $changes['sfx'];
        }
        // Si cambia lo que se le pide a la IA, se diseña de nuevo.
        foreach (['instructions', 'mode'] as $key) {
            if (isset($changes[$key])) {
                $config[$key] = $changes[$key];
                $config['storyboard'] = null;
            }
        }
        $config['storyboard'] = $changes['storyboard'] ?? $config['storyboard'];

        $video = new AiVideo(['preset_id' => $source->preset_id, 'requested_by' => $userId, 'title' => Str::limit($source->title, 70, '') . ' · corregido']);
        $video->uuid = (string) Str::uuid();
        $video->requester_type = 'admin';
        File::ensureDirectoryExists(self::workPath($video) . '/assets');
        File::copyDirectory(self::workPath($source) . '/assets/img', self::workPath($video) . '/assets/img');
        File::copy($voice, self::workPath($video) . '/assets/voz.mp3');
        $video->config = $config;
        $video->save();

        return $video;
    }

    /** Devuelve el tipo real del archivo (por contenido, no por su nombre). */
    protected static function check($file, array $types, int $maxMb, string $message): string
    {
        $type = $file instanceof UploadedFile && $file->isValid() && $file->getSize() <= $maxMb * 1024 * 1024 ? (string) $file->getMimeType() : '';
        if (!in_array($type, $types, true)) {
            throw new ApplicationException($message);
        }
        if (str_starts_with($type, 'image/')) {
            $info = @getimagesize($file->getRealPath());
            if (!$info || $info[0] > 6000 || $info[1] > 6000) {
                throw new ApplicationException($message);
            }
        }

        return $type;
    }

    /** Convierte los videos subidos a un formato que el render entiende y anota su forma. */
    protected static function prepare(array $images, string $dir, array $env): array
    {
        foreach ($images as $name => $item) {
            if (empty($item['source']) || !is_file("{$dir}/{$item['source']}")) {
                continue;
            }
            $probe = Process::timeout(60)->env($env)->run(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file', '-select_streams', 'v:0',
                '-show_entries', 'format=duration', '-of', 'csv=p=0', "{$dir}/{$item['source']}"]);
            $seconds = (float) trim($probe->output());
            // Sin audio, máximo 20 s; si es más corto se congela el último cuadro.
            self::run(['nice', 'ffmpeg', '-v', 'error', '-y', '-protocol_whitelist', 'file', '-i', "{$dir}/{$item['source']}", '-an',
                '-vf', "scale='min(1080,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,fps=30,tpad=stop_mode=clone:stop_duration=20",
                '-t', '20', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-g', '30', '-movflags', '+faststart', "{$dir}/{$item['file']}"], $dir, $env, 300);
            $size = Process::timeout(60)->env($env)->run(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height', '-of', 'csv=p=0', "{$dir}/{$item['file']}"]);
            [$w, $h] = array_map('intval', explode(',', trim($size->output()) . ',0'));
            File::delete("{$dir}/{$item['source']}");
            $images[$name] = ['file' => $item['file'], 'tall' => $h > $w,
                'desc' => 'video ' . ($h > $w ? 'vertical' : 'horizontal') . ($seconds ? ' de ' . round($seconds) . ' s' : '') . ': ' . ($item['about'] ?? '')];
        }

        return $images;
    }

    /** Produce un video ya reclamado. Lo llama el comando viral:render-videos. */
    public static function produce(AiVideo $video): void
    {
        $dir = self::workPath($video);
        $config = (array) $video->config;
        File::ensureDirectoryExists($dir . '/assets/img');
        foreach (['hyperframes.json', 'package.json'] as $f) {
            File::copy(plugins_path('aero/viral/engine/' . $f), "{$dir}/{$f}");
        }
        $env = ['HOME' => getenv('HOME') ?: '/home/www', 'npm_config_cache' => (getenv('HOME') ?: '/home/www') . '/.npm', 'PATH' => '/usr/local/bin:/usr/bin:/bin'];

        self::stage($video, 'voice');
        // Antes de pagar la voz: si un archivo no sirve, falla sin costo.
        $config['images'] = self::prepare((array) ($config['images'] ?? []), $dir . '/assets/img', $env);
        $video->config = $config;
        $video->save();
        // La voz se paga: si ya existe (reintento) no se vuelve a pedir.
        if (empty($config['words']) || !is_file($dir . '/assets/voz.mp3')) {
            $config['words'] = self::narrate($config, $dir);
            $video->config = $config;
            $video->save();
        }

        self::stage($video, 'storyboard');
        if (empty($config['storyboard'])) {
            $config['storyboard'] = Storyboard::write($config['script'], $config, $dir . '/assets/img');
            $video->config = $config;
            $video->save();
        }

        self::stage($video, 'render');
        $track = (string) ($config['music'] ?? '');
        $music = !empty($config['music_file']) ? "{$dir}/assets/img/{$config['music_file']}"
            : (in_array($track, self::GENERATED, true) ? $track : ($track !== '' ? storage_path('app/media/audio-backgrounds/' . $track) : null));
        File::put($dir . '/spec.json', json_encode([
            'look'   => $config['look'] ?? null,
            'layout' => $config['layout'] ?? null,
            'card'   => self::card($config['script']),
            'words'  => $config['words'],
            'scenes' => $config['storyboard'],
            'brand'  => $config['brand'],
            'images' => array_map(static fn ($i) => $i['file'], (array) $config['images']),
            'tall'   => array_keys(array_filter((array) $config['images'], static fn ($i) => !empty($i['tall']))),
            'logo'   => $config['logo'] ?? null,
            'music'  => $music,
            'sfx'    => $config['sfx'] ?? true,
        ], JSON_UNESCAPED_UNICODE));

        self::run(['python3', plugins_path('aero/viral/engine/engine.py'), $dir], $dir, $env, 600);
        self::run(['nice', '-n', '10', 'npx', '--yes', 'hyperframes@0.8.146', 'render', '-o', 'video.mp4'], $dir, $env, 1500);

        $path = 'viral/videos-ia/' . $video->uuid . '.mp4';
        $stream = fopen($dir . '/video.mp4', 'r');
        MediaLibrary::instance()->put($path, $stream);
        is_resource($stream) && fclose($stream);
        File::delete($dir . '/video.mp4');

        $video->output_path = $path;
        $video->error_message = null;
        self::stage($video, 'ready');
    }

    /** Locución con los tiempos de cada palabra. */
    public static function speak(string $voiceId, string $text, string $target): array
    {
        $key = self::elevenKey() ?? throw new RuntimeException('Falta la llave de ElevenLabs.');
        $response = Http::timeout(180)->withOptions(['force_ip_resolve' => 'v4'])->withHeaders(['xi-api-key' => $key])
            ->post("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}/with-timestamps?output_format=mp3_44100_128", [
                'text' => $text, 'model_id' => 'eleven_multilingual_v2',
            ]);
        if ($response->failed()) {
            throw new RuntimeException($response->json('detail.message') ?? ('ElevenLabs respondió ' . $response->status() . '.'));
        }
        File::put($target, base64_decode($response->json('audio_base64', '')));

        return self::words((array) $response->json('alignment'));
    }

    /** Párrafos hablados; los que empiezan con «#» son un cartel final y no se leen. */
    public static function lines(string $script): array
    {
        $lines = [];
        foreach (preg_split('/\n+/', $script) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $second = (bool) preg_match('/^[—–]/u', $line);
            $lines[] = ['text' => trim(preg_replace('/^[—–]\s*/u', '', $line)), 'second' => $second];
        }

        return $lines;
    }

    /** Cartel final «# 2030 | Un año después…» → [grande, pequeño]. */
    public static function card(string $script): ?array
    {
        if (!preg_match('/^\s*#\s*(.+)$/mu', $script, $m)) {
            return null;
        }

        return array_map('trim', explode('|', $m[1], 2) + [1 => '']);
    }

    /**
     * Locución del pedido. El caso simple (una voz de ElevenLabs) es una sola llamada; con dos voces,
     * Fish Audio, velocidad o cartel se genera párrafo por párrafo y se une.
     */
    protected static function narrate(array $config, string $dir): array
    {
        $target = $dir . '/assets/voz.mp3';
        $speed = (float) ($config['speed'] ?? 1) ?: 1.0;
        $second = $config['voice2_id'] ?? null;
        if (!$second && $speed === 1.0 && !str_starts_with($config['voice_id'], 'fish:') && !self::card($config['script'])) {
            return self::speak($config['voice_id'], $config['script'], $target);
        }

        $words = $inputs = [];
        $filter = $labels = '';
        $offset = 0.0;
        foreach (self::lines($config['script']) as $i => $line) {
            $voice = $line['second'] && $second ? $second : $config['voice_id'];
            // La voz está en el nombre del archivo: un reintento no la vuelve a pagar.
            $raw = $dir . '/linea-' . $i . '-' . md5($voice . $line['text']);
            $fish = str_starts_with($voice, 'fish:');
            if (!is_file("{$raw}.mp3") || !is_file("{$raw}.json")) {
                $said = $fish ? self::speakFish(substr($voice, 5), $line['text'], "{$raw}.mp3") : self::speak($voice, $line['text'], "{$raw}.mp3");
                File::put("{$raw}.json", json_encode($said));
            }
            $wav = "{$raw}.wav";
            self::run(['nice', 'ffmpeg', '-v', 'error', '-y', '-i', "{$raw}.mp3", '-af',
                ($fish ? 'silenceremove=start_periods=1:start_threshold=-45dB,areverse,silenceremove=start_periods=1:start_threshold=-45dB,areverse,' : '')
                . "atempo={$speed},loudnorm=I=-16:TP=-1.5", '-ar', '44100', '-ac', '1', $wav], $dir, ['PATH' => '/usr/local/bin:/usr/bin:/bin'], 120);
            $seconds = (filesize($wav) - 44) / 88200;
            $said = json_decode(File::get("{$raw}.json"), true) ?: self::estimate($line['text'], $seconds * $speed);
            foreach ($said as $n => $w) {
                $words[] = ['w' => ($n === 0 && $line['second'] ? '—' : '') . $w['w'],
                    's' => round($offset + $w['s'] / $speed, 3), 'e' => round($offset + min($seconds, $w['e'] / $speed), 3)];
            }
            $inputs[] = '-i';
            $inputs[] = $wav;
            $filter .= "[{$i}:a]apad=pad_dur=0.5[a{$i}];";
            $labels .= "[a{$i}]";
            $offset += $seconds + 0.5;
        }
        if (!$words) {
            throw new RuntimeException('El guion no tiene texto que leer.');
        }
        $n = count($inputs) / 2;
        self::run(array_merge(['nice', 'ffmpeg', '-v', 'error', '-y'], $inputs,
            ['-filter_complex', "{$filter}{$labels}concat=n={$n}:v=0:a=1", '-b:a', '128k', $target]), $dir, ['PATH' => '/usr/local/bin:/usr/bin:/bin'], 300);

        return $words;
    }

    /** Fish Audio no devuelve tiempos: [] y luego se reparten según el largo de cada palabra. */
    public static function speakFish(string $voiceId, string $text, string $target): array
    {
        $key = self::providerKey('fish') ?? throw new RuntimeException('Falta la llave de Fish Audio en Llaves de proveedores.');
        $response = Http::timeout(180)->withToken($key)->withHeaders(['model' => config('aero.viral::fish_model', 's3-pro-free')])
            ->post('https://api.fish.audio/v1/tts', ['text' => $text, 'reference_id' => $voiceId, 'format' => 'mp3', 'mp3_bitrate' => 128]);
        if ($response->failed()) {
            throw new RuntimeException($response->json('message') ?? ('Fish Audio respondió ' . $response->status() . '.'));
        }
        File::put($target, $response->body());

        return [];
    }

    public static function estimate(string $text, float $seconds): array
    {
        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $weight = static fn ($t) => mb_strlen($t) + (preg_match('/[.,;:?!…]$/u', $t) ? 5 : 1);
        $total = array_sum(array_map($weight, $tokens)) ?: 1;
        $at = 0.0;

        return array_map(static function ($t) use (&$at, $weight, $total, $seconds) {
            $start = $at;
            $at += $weight($t) / $total * $seconds;

            return ['w' => $t, 's' => round($start, 3), 'e' => round($at, 3)];
        }, $tokens);
    }

    public static function words(array $alignment): array
    {
        $words = [];
        $word = null;
        foreach ((array) ($alignment['characters'] ?? []) as $i => $char) {
            if (trim($char) === '') {
                $word && $words[] = $word;
                $word = null;
                continue;
            }
            $word ??= ['w' => '', 's' => $alignment['character_start_times_seconds'][$i], 'e' => 0];
            $word['w'] .= $char;
            $word['e'] = $alignment['character_end_times_seconds'][$i];
        }
        $word && $words[] = $word;
        if (!$words) {
            throw new RuntimeException('ElevenLabs no devolvió los tiempos de la voz.');
        }

        return $words;
    }

    protected static function elevenKey(): ?string
    {
        return self::providerKey('elevenlabs');
    }

    protected static function providerKey(string $provider): ?string
    {
        return \Aero\Viral\Models\ProviderKey::active($provider);
    }

    protected static function run(array $command, string $dir, array $env, int $timeout): void
    {
        $result = Process::path($dir)->env($env)->timeout($timeout)->run($command);
        if ($result->failed()) {
            \Log::error('Viral video: ' . mb_substr($result->errorOutput() ?: $result->output(), -3000));
            throw new RuntimeException('No se pudo renderizar el video.');
        }
    }

    protected static function stage(AiVideo $video, string $status): void
    {
        $video->status = $status;
        $video->save();
    }

    public static function present(AiVideo $video): array
    {
        $url = $video->output_path ? MediaLibrary::url($video->output_path) : null;

        return [
            'id'     => $video->id,
            'title'  => $video->title,
            'status' => $video->status,
            'url'    => $url ? (parse_url($url, PHP_URL_PATH) ?: $url) : null,
            'error'  => $video->error_message,
            'date'   => $video->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
        ];
    }
}
