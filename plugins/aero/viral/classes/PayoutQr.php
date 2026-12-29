<?php namespace Aero\Viral\Classes;

use Aero\Viral\Models\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use October\Rain\Exception\ApplicationException;

/**
 * QR bancario con el que el creador cobra. Exige identidad verificada. Se valida como imagen real y se
 * reescribe como PNG (sin metadatos, sin pérdida para que siga leyéndose). Privado, en storage/app.
 */
class PayoutQr
{
    public const MAX_BYTES = 5242880;
    public const MAX_SIDE = 1600;
    public const DIR = 'viral/payout-qr';

    public static function store(Application $app, ?UploadedFile $file): void
    {
        if ($app->kyc_status !== 'verified') {
            throw new ApplicationException('Primero verifica tu identidad.');
        }
        if (!$file || !$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new ApplicationException('Sube la imagen de tu QR (JPG, PNG o WebP, máximo 5 MB).');
        }
        $info = @getimagesize($file->getRealPath());
        $src = $info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && max($info[0], $info[1]) <= 6000
            ? @imagecreatefromstring((string) file_get_contents($file->getRealPath()))
            : null;
        if (!$src) {
            throw new ApplicationException('Sube la imagen de tu QR en JPG, PNG o WebP.');
        }

        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagepng($out);

        $path = self::DIR . '/' . $app->uuid . '.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());
        $app->forceFill(['payout_qr_path' => $path, 'payout_qr_at' => now()])->save();
    }

    public static function contents(?Application $app): ?string
    {
        $disk = Storage::disk('local');

        return $app && $app->payout_qr_path && $disk->exists($app->payout_qr_path) ? $disk->get($app->payout_qr_path) : null;
    }
}
