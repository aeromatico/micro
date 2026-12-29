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
        if (!empty($input['folder'])) {
            $from = Library::forAd(new Account($requester, $userId), $input['folder']);
            // Al ajustar se conservan la foto y el logo del anuncio.
            if (!$parent) {
                $photo ??= $from['photo'];
                $logo ??= $from['logo'];
            }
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
        foreach ([$photo, $logo] as $image) {
            if ($image === null) {
                continue;
            }
            $info = $image instanceof UploadedFile && $image->isValid() && $image->getSize() <= 8 * 1024 * 1024 ? @getimagesize($image->getRealPath()) : false;
            if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 30000000) {
                throw new ApplicationException('Las imágenes deben ser JPG, PNG o WebP de hasta 8 MB.');
            }
        }
        $format = Formats::key($input['format'] ?? null);
        if (!$parent && $format && Formats::ALL[$format][3] && !$photo) {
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
            // Al ajustar se heredan la foto y el logo, salvo que suba otros.
            foreach (['photo.png' => $photo, 'logo.png' => $logo] as $file => $image) {
                if ($image !== null) {
                    self::shrink($image->getRealPath(), "{$dir}/{$file}", $file === 'logo.png' ? 1024 : 1536);
                } elseif ($parent && File::exists(self::workPath($parent) . "/{$file}")) {
                    File::copy(self::workPath($parent) . "/{$file}", "{$dir}/{$file}");
                }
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
        $read = static fn (string $file) => File::exists("{$dir}/{$file}") ? self::uri(File::get("{$dir}/{$file}")) : null;
        $photo = $read('photo.png');
        $logo = $read('logo.png');
        $refs = array_filter(['photo' => $photo, 'logo' => $logo]);

        if ($base = $config['base'] ?? null) {
            // Un cambio edita la imagen anterior: no hace falta el director.
            $refs = ['previous' => self::uri(MediaLibrary::instance()->get($base['file']))] + $refs;
            $change = "Edit the first attached ad. Apply only this change, requested in Spanish, and keep everything else identical: «{$config['prompt']}». Aspect ratio {$config['ratio']}.";
            !empty($config['palette']) && $change .= ' Brand colours: ' . implode(', ', Palette::colors($config['palette'])) . '.';
            $ads = [['format' => $base['format'], 'title' => $base['title'], 'idea' => $config['prompt'], 'prompt' => $change]];
        } else {
            $ads = AdDesigner::plan($config, Formats::pick($config['format'] ?? null, (bool) $photo), $photo, $logo);
        }

        $guard = AdDesigner::guard(array_keys($refs));
        $images = ImageGen::generate($config['mode'], array_map(static fn ($a) => $a['prompt'] . $guard, $ads), array_values($refs), Formats::RATIOS[$config['ratio']][1]);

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
