<?php namespace Aero\Viral\Classes\Ads;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Classes\Logo\Palette;
use Aero\Viral\Classes\ViralAi;
use Aero\Viral\Models\Ad;
use ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Media\Classes\MediaLibrary;

/** Ads IA: valida el pedido, lo diseña y guarda las imágenes. */
class AdFactory
{
    public const MAX_PENDING = 3;

    public static function workPath(Ad $ad): string
    {
        return storage_path('app/viral-ads/' . $ad->uuid);
    }

    public static function request(int $userId, string $requester, array $input, $photo, $logo, ?Ad $parent = null, bool $charge = false): Ad
    {
        $images = [];
        if (!empty($input['folder'])) {
            $from = Library::forAd(new Account($requester, $userId), $input['folder']);
            // Al ajustar se conservan las imágenes del anuncio.
            $images = $parent ? [] : $from;
        }
        foreach (['logo' => $logo, 'product' => $photo] as $role => $file) {
            $file === null || array_unshift($images, ['file' => $file, 'role' => $role, 'about' => '']);
        }
        $clean = static fn ($key, int $max) => trim(mb_substr((string) ($input[$key] ?? ''), 0, $max));
        $base = null;
        if ($parent) {
            $base = ((array) $parent->concepts)[(int) ($input['concept'] ?? -1)] ?? throw new ApplicationException('Elige el anuncio que quieres ajustar.');
        }
        $name = $parent ? (string) $parent->config['name'] : $clean('name', 40);
        $prompt = $clean('prompt', 1200);
        if ($name === '') {
            throw new ApplicationException('Escribe el nombre de la marca.');
        }
        if (mb_strlen($prompt) < ($parent ? 3 : 10)) {
            throw new ApplicationException($parent ? 'Escribe qué quieres cambiar.' : 'Cuenta qué vendes u ofreces.');
        }
        foreach (array_column($images, 'file') as $image) {
            $info = $image instanceof UploadedFile && $image->isValid() && $image->getSize() <= 8 * 1024 * 1024 ? @getimagesize($image->getRealPath()) : false;
            if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 30000000) {
                throw new ApplicationException('Las imágenes deben ser JPG, PNG o WebP de hasta 8 MB.');
            }
        }
        $format = Formats::key($input['format'] ?? null);
        if (!$parent && $format && Formats::ALL[$format][3] && !self::hasPhoto($images)) {
            throw new ApplicationException('Ese formato necesita la foto del producto.');
        }
        if (Ad::where('requester_type', $requester)->where('requested_by', $userId)->whereIn('status', ['queued', 'working'])->count() >= self::MAX_PENDING) {
            throw new ApplicationException('Ya tienes ' . self::MAX_PENDING . ' pedidos en curso. Espera a que terminen.');
        }

        $ad = new Ad;
        $ad->uuid = (string) Str::uuid();
        $ad->requested_by = $userId;
        $ad->requester_type = $requester;
        $ad->parent_id = $parent?->id;
        $dir = self::workPath($ad);
        File::ensureDirectoryExists($dir);
        try {
            // Al ajustar se heredan las imágenes, salvo que suba otras.
            $refs = [];
            if ($parent && !$images) {
                foreach ($refs = self::refs($parent) as $ref) {
                    File::copy(self::workPath($parent) . '/' . $ref['file'], $dir . '/' . $ref['file']);
                }
            }
            foreach ($images as $i => $image) {
                $refs[] = ['file' => 'ref-' . ($i + 1) . '.png', 'role' => $image['role'], 'about' => $image['about']];
                self::shrink($image['file']->getRealPath(), $dir . '/ref-' . ($i + 1) . '.png', $image['role'] === 'logo' || count($images) > 2 ? 1024 : 1536);
            }
            $ad->config = [
                'name'    => $name,
                'prompt'  => $prompt,
                'text'    => $parent ? '' : $clean('text', 120),
                'contact' => $parent ? (string) ($parent->config['contact'] ?? '') : $clean('contact', 80),
                'format'  => $parent ? ($base['format'] ?? null) : $format,
                'ratio'   => Formats::ratio($input['ratio'] ?? $parent?->config['ratio'] ?? null),
                'palette' => Palette::key($input['palette'] ?? null) ?? ($parent?->config['palette'] ?? null),
                'mode'    => ViralAi::mode($input['mode'] ?? null),
                'base'    => $base,
                'images'  => $refs,
            ];
            // Se cobra al final, cuando el pedido ya es válido; si no se guarda, se devuelve.
            if ($charge) {
                $ad->credit_tx_id = AdBilling::charge($userId, $ad->config['mode'], $ad->uuid);
            }
            $ad->save();
        } catch (\Throwable $e) {
            AdBilling::refund($ad);
            File::deleteDirectory($dir);
            if (class_exists(\Aero\Credits\Classes\Exceptions\InsufficientCreditsException::class) && $e instanceof \Aero\Credits\Classes\Exceptions\InsufficientCreditsException) {
                throw new ApplicationException('Te falta saldo para este anuncio.');
            }
            throw $e;
        }

        return $ad;
    }

    /** Deja limpias las fotos que lo necesitan (bocetos, muestras, lo que la nota pide quitar): así no se cuela en ninguna propuesta. */
    protected static function clean(string $mode, array $refs, array $cleanups, string $dir): array
    {
        foreach (array_filter($cleanups) as $i => $what) {
            $prompt = "Edit the attached picture. {$what}\nKeep the main subject exactly as it is: same character, face, clothes, objects, colours and drawing style. Fill what you erase with the plain background. Do not add anything, no text.";
            try {
                [$w, $h] = getimagesize("{$dir}/{$refs[$i]['file']}");
                $size = $w > $h * 1.15 ? '1536x1024' : ($h > $w * 1.15 ? '1024x1536' : '1024x1024');
                $image = ImageGen::generate($mode, [$prompt], [$refs[$i]['uri']], $size)[0];
                if (is_string($image)) {
                    File::put("{$dir}/{$refs[$i]['file']}", $image);
                    $refs[$i]['uri'] = self::uri($image);
                }
            } catch (\Throwable $e) {
                \Log::warning('Viral ads: no se pudo limpiar un recurso: ' . $e->getMessage());
            }
        }

        return $refs;
    }

    /** Control de calidad: corrige una vez las propuestas con fallas y se queda con la mejor versión. Nunca impide entregar. */
    protected static function polish(array $config, array $refs, array $images): array
    {
        try {
            $problems = array_filter(array_map(static fn ($png) => AdDesigner::review($config, $refs, $png), array_filter($images, 'is_string')));
            if (!$problems) {
                return $images;
            }
            $prompts = $inputs = [];
            foreach ($problems as $i => $list) {
                $all = [['role' => 'previous', 'about' => '', 'uri' => self::uri($images[$i])], ...$refs];
                $prompts[] = "Edit the first attached ad. Fix only this and keep everything else identical:\n- " . implode("\n- ", $list) . AdDesigner::guard($all, (string) $config['contact']);
                $inputs[] = array_column($all, 'uri');
            }
            $fixed = array_combine(array_keys($problems), ImageGen::generate($config['mode'], $prompts, $inputs, Formats::RATIOS[$config['ratio']][1]));
            $used = [];
            foreach (array_filter($fixed, 'is_string') as $i => $png) {
                if (AdDesigner::improved($config, $refs, $problems[$i], $images[$i], $png)) {
                    $images[$i] = $png;
                    $used[] = $i;
                }
            }
            \Log::info('Viral ads: revisión', ['fallas' => $problems, 'corregidas' => $used]);
        } catch (\Throwable $e) {
            \Log::warning('Viral ads: no se pudo revisar: ' . $e->getMessage());
        }

        return $images;
    }

    /** ¿Hay algo que mostrar? El logo, el fondo y las referencias no cuentan como foto. */
    protected static function hasPhoto(array $images): bool
    {
        return (bool) array_filter($images, static fn ($i) => in_array($i['role'], [null, 'product', 'photo', 'screenshot'], true));
    }

    /** Imágenes del pedido. Los anteriores a la 1.28 solo tenían foto y logo, sin anotarlas. */
    protected static function refs(Ad $ad): array
    {
        $refs = $ad->config['images'] ?? [
            ['file' => 'photo.png', 'role' => 'product', 'about' => ''], ['file' => 'logo.png', 'role' => 'logo', 'about' => ''],
        ];

        return array_values(array_filter($refs, static fn ($ref) => File::exists(self::workPath($ad) . '/' . $ref['file'])));
    }

    /** PNG acotado: se reescribe la imagen (conserva la transparencia) y no viaja nada más. */
    protected static function shrink(string $source, string $target, int $max): void
    {
        $src = @imagecreatefromstring(File::get($source)) ?: throw new ApplicationException('No se pudo leer la imagen.');
        $scale = min(1, $max / max(imagesx($src), imagesy($src)));
        $w = max(1, (int) (imagesx($src) * $scale));
        $h = max(1, (int) (imagesy($src) * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
        imagepng($out, $target);
    }

    protected static function uri(string $bytes): string
    {
        return 'data:image/png;base64,' . base64_encode($bytes);
    }

    /** Lo llama viral:design-ads con el pedido ya reclamado. */
    public static function produce(Ad $ad): void
    {
        $dir = self::workPath($ad);
        $config = (array) $ad->config;
        $refs = array_map(static fn ($ref) => $ref + ['uri' => self::uri(File::get("{$dir}/{$ref['file']}"))], self::refs($ad));

        if ($base = $config['base'] ?? null) {
            // Un cambio edita la imagen anterior: no hace falta el director.
            array_unshift($refs, ['role' => 'previous', 'about' => '', 'uri' => self::uri(MediaLibrary::instance()->get($base['file']))]);
            $change = "Edit the first attached ad. Apply only this change, requested in Spanish, and keep everything else identical: «{$config['prompt']}». Aspect ratio {$config['ratio']}.";
            !empty($config['palette']) && $change .= ' Brand colours: ' . implode(', ', Palette::colors($config['palette'])) . '.';
            $ads = [['format' => $base['format'], 'title' => $base['title'], 'idea' => $config['prompt'], 'prompt' => $change]];
        } else {
            [$ads, $roles, $cleanups] = AdDesigner::plan($config, Formats::pick($config['format'] ?? null, self::hasPhoto($refs)), $refs);
            // Lo que el director reconoció (p. ej. un logo sin marcar) queda guardado para los cambios.
            foreach ($roles as $i => $role) {
                $refs[$i]['role'] = $config['images'][$i]['role'] = $role;
            }
            $ad->config = $config;
            $refs = self::clean($config['mode'], $refs, $cleanups, $dir);
        }

        $guard = AdDesigner::guard($refs, $base ? '' : (string) ($config['contact'] ?? ''));
        $images = ImageGen::generate($config['mode'], array_map(static fn ($a) => $a['prompt'] . $guard, $ads), array_column($refs, 'uri'), Formats::RATIOS[$config['ratio']][1]);
        // Un cambio lo pide la persona sobre algo que ya vio; lo nuevo se revisa antes de entregarlo.
        $base || $images = self::polish($config, $refs, $images);

        $concepts = [];
        $error = null;
        foreach ($images as $i => $image) {
            if (!is_string($image)) {
                $error = $image;
                continue;
            }
            $file = "viral/ads/{$ad->uuid}/" . (Str::slug($config['name']) ?: 'anuncio') . '-' . ($i + 1) . '.png';
            MediaLibrary::instance()->put($file, $image);
            $concepts[] = $ads[$i] + ['file' => $file];
        }
        if (!$concepts) {
            throw $error;
        }

        $ad->concepts = $concepts;
        $ad->status = 'ready';
        $ad->error_message = null;
        $ad->save();
    }

    public static function present(Ad $ad): array
    {
        $concepts = [];
        foreach ($ad->status === 'ready' ? (array) $ad->concepts : [] as $i => $c) {
            $url = MediaLibrary::url($c['file']);
            $concepts[] = [
                'index'  => $i,
                'title'  => $c['title'],
                'idea'   => $c['idea'],
                'format' => Formats::ALL[$c['format']][0] ?? '',
                'image'  => parse_url($url, PHP_URL_PATH) ?: $url,
            ];
        }

        return [
            'id'       => $ad->id,
            'name'     => $ad->config['name'] ?? '',
            'prompt'   => $ad->config['prompt'] ?? '',
            'ratio'    => $ad->config['ratio'] ?? '4:5',
            'mode'     => $ad->config['mode'] ?? 'normal',
            'status'   => $ad->status,
            'error'    => $ad->error_message,
            'date'     => $ad->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
            'concepts' => $concepts,
        ];
    }
}
