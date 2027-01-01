<?php namespace Aero\TwoFactor\Classes;

use Aero\TwoFactor\Models\Secret;
use ApplicationException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\RateLimiter;
use Log;
use PragmaRX\Google2FA\Google2FA;
use Session;

class TwoFactor
{
    /** Marca de «esta sesión ya dio el código»: [id de usuario, id del secreto]. */
    const SESSION_OK = 'aero_twofactor.ok';

    const SESSION_BACK = 'aero_twofactor.back';

    const MAX_TRIES = 5;

    const TRY_SECONDS = 300;

    /** ±30 s de tolerancia por si el reloj del teléfono está algo desfasado. */
    const WINDOW = 1;

    public static function secretFor(int $userId): ?Secret
    {
        return Secret::where('backend_user_id', $userId)->first();
    }

    public static function newSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    public static function qrSvg(string $login, string $secret): string
    {
        $uri = (new Google2FA)->getQRCodeUrl('Market', $login, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString($uri);

        return preg_replace('/^<\?xml.*?\?>\s*/', '', $svg);
    }

    /** Paso de tiempo del código, o null si no vale. */
    public static function matchStep(string $secret, string $code, int $lastStep = 0): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $step = (new Google2FA)->verifyKeyNewer($secret, $code, $lastStep, self::WINDOW);

        return is_int($step) ? $step : null;
    }

    /** Activa la verificación y devuelve los códigos de recuperación (se muestran una sola vez). */
    public static function enable(int $userId, string $secret, int $step): array
    {
        if (self::secretFor($userId)) {
            throw new ApplicationException('La verificación en dos pasos ya está activa.');
        }

        [$plain, $hashed] = self::makeRecoveryCodes();
        $row = Secret::create([
            'backend_user_id' => $userId, 'secret' => $secret, 'recovery_codes' => $hashed, 'last_step' => $step,
        ]);
        self::markVerified($row);
        Log::notice('aero.twofactor: verificación activada', ['user' => $userId, 'ip' => request()->ip()]);

        return $plain;
    }

    public static function renewRecoveryCodes(Secret $row): array
    {
        [$plain, $hashed] = self::makeRecoveryCodes();
        $row->recovery_codes = $hashed;
        $row->save();

        return $plain;
    }

    /** Comprueba un código (de la app o de recuperación) y lo consume. Lanza si hay demasiados intentos. */
    public static function consume(Secret $row, string $code): bool
    {
        $key = 'aero_twofactor:' . $row->backend_user_id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw new ApplicationException('Demasiados intentos. Espera ' . ceil(RateLimiter::availableIn($key) / 60) . ' min y vuelve a probar.');
        }
        // Se cuenta antes de comprobar: peticiones simultáneas no ganan intentos extra.
        RateLimiter::hit($key, self::TRY_SECONDS);

        if (self::consumeTotp($row, $code) || self::consumeRecovery($row, $code)) {
            RateLimiter::clear($key);

            return true;
        }

        Log::warning('aero.twofactor: código incorrecto', ['user' => $row->backend_user_id, 'ip' => request()->ip()]);

        return false;
    }

    protected static function consumeTotp(Secret $row, string $code): bool
    {
        $step = self::matchStep($row->secret, $code, (int) $row->last_step);

        // El UPDATE condicional hace que un mismo código no sirva dos veces.
        return $step !== null
            && Secret::where('id', $row->id)->where('last_step', '<', $step)->update(['last_step' => $step]) === 1;
    }

    protected static function consumeRecovery(Secret $row, string $code): bool
    {
        $code = self::normalizeRecovery($code);
        if (strlen($code) !== 12) {
            return false;
        }

        return \Db::transaction(function () use ($row, $code) {
            $fresh = Secret::where('id', $row->id)->lockForUpdate()->first();
            $codes = (array) $fresh?->recovery_codes;
            $left = array_values(array_filter($codes, fn ($h) => !hash_equals($h, self::hashRecovery($code))));
            if (count($left) === count($codes)) {
                return false;
            }
            $fresh->recovery_codes = $left;
            $fresh->save();
            Log::notice('aero.twofactor: código de recuperación usado', ['user' => $row->backend_user_id, 'quedan' => count($left), 'ip' => request()->ip()]);

            return true;
        });
    }

    public static function markVerified(Secret $row): void
    {
        Session::migrate(true);
        Session::put(self::SESSION_OK, [(int) $row->backend_user_id, (int) $row->id]);
    }

    public static function isVerified(Secret $row): bool
    {
        return Session::get(self::SESSION_OK) === [(int) $row->backend_user_id, (int) $row->id];
    }

    protected static function makeRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $raw = '';
            for ($j = 0; $j < 12; $j++) {
                $raw .= 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)];
            }
            $plain[] = implode('-', str_split($raw, 4));
        }

        return [$plain, array_map(fn ($c) => self::hashRecovery(self::normalizeRecovery($c)), $plain)];
    }

    protected static function normalizeRecovery(string $code): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($code));
    }

    protected static function hashRecovery(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
