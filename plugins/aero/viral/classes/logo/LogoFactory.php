<?php namespace Aero\Viral\Classes\Logo;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Models\Logo;
use ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Media\Classes\MediaLibrary;
use RuntimeException;
use ZipArchive;

/** Logos IA: valida el pedido, lo diseña y arma el kit descargable de cada concepto. */
class LogoFactory
{
    public const MAX_PENDING = 3;
    public const USES = ['sketch', 'redesign', 'reference'];

    public static function workPath(Logo $logo): string
    {
        return storage_path('app/viral-logos/' . $logo->uuid);
    }

    public static function request(int $userId, string $requester, array $input, $image, ?Logo $parent = null, bool $charge = false, $fontFile = null): Logo
    {
        if (!empty($input['folder']) && !$parent) {
            $from = Library::forLogo(new Account($requester, $userId), $input['folder']);
            $about = $image === null ? $from['about'] : '';
            $image ??= $from['image'];
            if (($input['font'] ?? '') === 'upload') {
                $fontFile ??= $from['font'];
            }
        }
        $name = trim(mb_substr((string) ($input['name'] ?? ''), 0, 40));
        $prompt = trim(mb_substr((string) ($input['prompt'] ?? ''), 0, 1200));
        $base = null;
        if ($parent) {
            $base = ((array) $parent->concepts)[(int) ($input['concept'] ?? -1)] ?? throw new ApplicationException('Elige el concepto que quieres ajustar.');
            $name = (string) ($parent->config['name'] ?? $name);
            $input['layout'] = $input['layout'] ?? ($parent->config['layout'] ?? 'left');
        }
        if ($name === '') {
            throw new ApplicationException('Escribe el nombre exacto de la marca.');
        }
        $palette = Palette::key($input['palette'] ?? null);
        $theme = Palette::theme($input['theme'] ?? $parent?->config['theme'] ?? null);
        // En «Hacer cambios» el texto sobra si lo que cambia es el color, la fuente o la disposición.
        $restyle = $parent && $prompt === '' && $image === null && (($palette && $palette !== ($parent->config['palette'] ?? null))
            || !in_array($input['font'] ?? '', ['', 'auto'], true) || $theme !== ($parent->config['theme'] ?? 'light') || Layout::key($input['layout']) !== ($parent->config['layout'] ?? 'left'));
        $palette ??= $parent?->config['palette'] ?? null;
        if (!$restyle && mb_strlen($prompt) < ($parent || $image ? 3 : 10)) {
            throw new ApplicationException($parent ? 'Escribe qué quieres cambiar, o elige otro color, fuente o disposición.' : 'Cuenta qué hace la marca y cómo la imaginas.');
        }
        if ($image !== null) {
            $info = $image instanceof UploadedFile && $image->isValid() && $image->getSize() <= 8 * 1024 * 1024 ? @getimagesize($image->getRealPath()) : false;
            if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 30000000) {
                throw new ApplicationException('La imagen debe ser JPG, PNG o WebP de hasta 8 MB.');
            }
        }
        if (Logo::where('requester_type', $requester)->where('requested_by', $userId)->whereIn('status', ['queued', 'working'])->count() >= self::MAX_PENDING) {
            throw new ApplicationException('Ya tienes ' . self::MAX_PENDING . ' diseños en curso. Espera a que terminen.');
        }

        $logo = new Logo;
        $logo->uuid = (string) Str::uuid();
        $logo->requested_by = $userId;
        $logo->requester_type = $requester;
        $logo->parent_id = $parent?->id;
        $dir = self::workPath($logo);
        File::ensureDirectoryExists($dir);
        if ($image !== null) {
            self::shrink($image->getRealPath(), $dir . '/ref.jpg');
        }
        // La fuente se consigue antes de cobrar; si luego no sirve para el nombre, el cobro se devuelve.
        try {
            $font = Fonts::fromRequest($input, $fontFile, $dir);
            if (!$font && $parent && !empty($parent->config['font'])) {
                $font = $parent->config['font'];
            }
        } catch (ApplicationException $e) {
            File::deleteDirectory($dir);
            throw $e;
        }
        $logo->config = [
            'name'      => $name,
            'prompt'    => $prompt,
            'layout'    => Layout::key($input['layout'] ?? null),
            'font'      => $font,
            'palette'   => $palette,
            'theme'     => $theme,
            'has_image' => $image !== null,
            'image_about' => $about ?? '',
            'image_use' => in_array($input['image_use'] ?? '', self::USES, true) ? $input['image_use'] : 'sketch',
            'base'      => $base,
            'mode'      => \Aero\Viral\Classes\ViralAi::mode($input['mode'] ?? null),
        ];
        // Se cobra al final, cuando el pedido ya es válido; si no se guarda, se devuelve.
        try {
            if ($charge) {
                $logo->credit_tx_id = LogoBilling::charge($userId, $logo->config['mode'], $logo->uuid);
            }
            $logo->save();
        } catch (\Throwable $e) {
            LogoBilling::refund($logo);
            File::deleteDirectory($dir);
            if (class_exists(\Aero\Credits\Classes\Exceptions\InsufficientCreditsException::class) && $e instanceof \Aero\Credits\Classes\Exceptions\InsufficientCreditsException) {
                throw new ApplicationException('Te falta saldo para este logo.');
            }
            throw $e;
        }

        return $logo;
    }

    /** JPG de 1024 px como máximo, sobre blanco: se reescribe la imagen y no viaja nada más. */
    protected static function shrink(string $source, string $target): void
    {
        $src = @imagecreatefromstring(File::get($source)) ?: throw new ApplicationException('No se pudo leer la imagen.');
        $scale = min(1, 1024 / max(imagesx($src), imagesy($src)));
        $w = max(1, (int) (imagesx($src) * $scale));
        $h = max(1, (int) (imagesy($src) * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
        imagejpeg($out, $target, 88);
    }

    /** Lo llama viral:design-logos con el pedido ya reclamado. */
    public static function produce(Logo $logo): void
    {
        $dir = self::workPath($logo);
        File::ensureDirectoryExists($dir);
        $config = (array) $logo->config;
        if (!empty($config['font']) && empty($config['font']['d'])) {
            $config['font'] += Fonts::outline($dir . '/font.bin', $config['name']);
        }
        $result = LogoDesigner::design($config + ['image' => !empty($config['has_image']) ? $dir . '/ref.jpg' : null], $dir);

        foreach ($result['concepts'] as $i => &$concept) {
            $concept['kit'] = self::kit($logo, $concept, $i, $dir);
        }
        unset($concept);

        $logo->concepts = $result['concepts'];
        $logo->config = $config + ['assumptions' => $result['assumptions']];
        $logo->status = 'ready';
        $logo->error_message = null;
        $logo->save();
    }

    /** Zip con SVG a color, negro y blanco, PNG y favicon. Devuelve la ruta en media. */
    protected static function kit(Logo $logo, array $concept, int $i, string $dir): string
    {
        $slug = Str::slug($logo->config['name']) ?: 'logo';
        $zipFile = "{$dir}/kit{$i}.zip";
        $zip = new ZipArchive;
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el kit.');
        }
        $pngs = [];
        // El kit trae todas las disposiciones, a color para fondo claro y oscuro, y a una tinta.
        foreach (Layout::ALL as $layout => [, $label]) {
            $light = Layout::compose($layout, $concept['versions']['light']['symbol'], $concept['versions']['light']['wordmark']);
            $dark = Layout::compose($layout, $concept['versions']['dark']['symbol'], $concept['versions']['dark']['wordmark']);
            if (!$light || !$dark) {
                continue;
            }
            $zip->addFromString("svg/{$slug}-{$label}.svg", $light);
            $zip->addFromString("svg/{$slug}-{$label}-fondo-oscuro.svg", $dark);
            $zip->addFromString("svg/{$slug}-{$label}-negro.svg", SvgSanitizer::mono($light, '#000000'));
            $zip->addFromString("svg/{$slug}-{$label}-blanco.svg", SvgSanitizer::mono($light, '#ffffff'));

            foreach (['' => $light, '-fondo-oscuro' => $dark] as $suffix => $svg) {
                preg_match('/viewBox="([^"]+)"/', $svg, $m);
                $box = preg_split('/[\s,]+/', trim($m[1]));
                $ratio = max(0.2, min(10, ((float) $box[2] ?: 1) / ((float) $box[3] ?: 1)));
                foreach ($layout === 'icon' ? [1024, 512, 180, 32] : [1600, 800] as $width) {
                    $height = max(1, (int) round($width / $ratio));
                    $png = "{$dir}/c{$i}-{$label}{$suffix}-{$width}.png";
                    // Chrome no abre ventanas diminutas: los tamaños chicos se dibujan en una mayor y se recortan.
                    LogoRender::page(LogoRender::img($svg, $width, $height), $png, max($width, 500), max($height, 500));
                    self::crop($png, $width, $height);
                    $zip->addFile($png, "png/{$slug}-{$label}{$suffix}-{$width}.png");
                    $pngs[] = $png;
                }
            }
        }
        $zip->close();
        File::delete($pngs);

        $path = "viral/logos/{$logo->uuid}/{$slug}-" . ($i + 1) . '.zip';
        MediaLibrary::instance()->put($path, File::get($zipFile));
        File::delete($zipFile);

        return $path;
    }

    protected static function crop(string $file, int $width, int $height): void
    {
        $src = imagecreatefrompng($file);
        if (imagesx($src) === $width && imagesy($src) === $height) {
            return;
        }
        $out = imagecreatetruecolor($width, $height);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopy($out, $src, 0, 0, 0, 0, $width, $height);
        imagepng($out, $file);
    }

    public static function present(Logo $logo): array
    {
        $concepts = [];
        foreach ($logo->status === 'ready' ? (array) $logo->concepts : [] as $i => $c) {
            $url = MediaLibrary::url($c['kit']);
            $concepts[] = [
                'index'  => $i,
                'name'   => $c['name'], 'type' => $c['type'], 'idea' => $c['idea'],
                // Como <img> en data URI: el navegador no ejecuta nada de un SVG mostrado así.
                'lockup' => 'data:image/svg+xml;base64,' . base64_encode($c['lockup']),
                'kit'    => parse_url($url, PHP_URL_PATH) ?: $url,
            ];
        }

        return [
            'id'       => $logo->id,
            'name'     => $logo->config['name'] ?? '',
            'prompt'   => $logo->config['prompt'] ?? '',
            'layout'   => $logo->config['layout'] ?? 'left',
            'font'     => $logo->config['font']['family'] ?? null,
            'theme'    => $logo->config['theme'] ?? 'light',
            'mode'     => $logo->config['mode'] ?? 'normal',
            'status'   => $logo->status,
            'error'    => $logo->error_message,
            'date'     => $logo->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
            'concepts' => $concepts,
        ];
    }
}
