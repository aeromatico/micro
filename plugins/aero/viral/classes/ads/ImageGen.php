<?php namespace Aero\Viral\Classes\Ads;

use Aero\Connector\Models\Connector;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Imágenes de OpenAI (gpt-image) a través del AI Gateway de Cloudflare. Solo se usa desde el proceso de fondo. */
class ImageGen
{
    /**
     * @param string[] $prompts
     * @param array $images data URI de referencia, comunes a todos los pedidos, o una lista por pedido
     * @return array<int, string|RuntimeException> PNG o el motivo, en el orden de los prompts
     */
    public static function generate(string $mode, array $prompts, array $images, string $size): array
    {
        $gateway = Connector::where('is_enabled', true)->find((int) config('aero.viral::ai.turbo_connector_id'));
        $account = $gateway->config['account_id'] ?? null;
        $token = $gateway->credentials['secret'] ?? null;
        if (!$account || !$token) {
            throw new RuntimeException('El generador de imágenes no está configurado.');
        }
        $settings = config("aero.viral::ads.{$mode}");
        $url = "https://api.cloudflare.com/client/v4/accounts/{$account}/ai/run";

        $responses = Http::pool(fn (Pool $pool) => array_map(function ($prompt, $i) use ($pool, $settings, $images, $size, $token, $gateway, $url) {
            $input = ['prompt' => $prompt, 'size' => $size, 'quality' => $settings['quality'], 'output_format' => 'png', 'background' => 'opaque'];
            $own = is_array($images[$i] ?? null) ? $images[$i] : $images;
            $own && $input['images'] = array_values($own);

            return $pool->withToken($token)->withHeaders(['cf-aig-gateway-id' => (string) ($gateway->config['gateway_id'] ?? '')])
                ->timeout(300)->post($url, ['model' => $settings['model'], 'input' => $input]);
        }, array_values($prompts), array_keys(array_values($prompts))));

        $out = [];
        foreach (array_values($prompts) as $i => $prompt) {
            try {
                $out[$i] = self::download($responses[$i]);
            } catch (\Throwable $e) {
                $out[$i] = new RuntimeException($e->getMessage());
            }
        }

        return $out;
    }

    protected static function download($response): string
    {
        if ($response instanceof \Throwable) {
            throw new RuntimeException('El generador de imágenes no respondió.');
        }
        $url = (string) $response->json('result.result.image', $response->json('result.image'));
        // La dirección la da el proveedor: solo se descarga de su almacenamiento.
        if (!$response->successful() || !preg_match('#^https://[a-z0-9.\-]+\.(r2\.cloudflarestorage\.com|r2\.dev)/#i', $url)) {
            \Log::warning('Viral ads: imagen rechazada: HTTP ' . $response->status() . ' ' . mb_substr($response->body(), 0, 300));
            if ($response->status() === 402) {
                // Saldo del gateway agotado: no es culpa del pedido y otro texto no lo arregla.
                \Log::error('Viral ads: sin saldo en Cloudflare AI Gateway, no se generan imágenes.');
                throw new RuntimeException('El generador de imágenes está en pausa. No es por tu pedido: vuelve a intentarlo más tarde.');
            }
            throw new RuntimeException('No se pudo generar la imagen (HTTP ' . $response->status() . '). Prueba con otro texto.');
        }
        $file = Http::timeout(90)->withOptions(['allow_redirects' => false])->get($url);
        $info = $file->successful() ? @getimagesizefromstring($file->body()) : false;
        if (!$info || $info['mime'] !== 'image/png') {
            throw new RuntimeException('No se pudo descargar la imagen.');
        }

        return $file->body();
    }
}
