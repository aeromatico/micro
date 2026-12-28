<?php namespace Aero\Viral\Classes\Logo;

use Aero\Connector\Models\Connector;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Símbolos en vector con Recraft, a través del AI Gateway de Cloudflare. Solo se usa desde el proceso de fondo. */
class Recraft
{
    /** @param string[] $colors hex */
    public static function symbol(string $prompt, array $colors, string $workDir): string
    {
        $gateway = Connector::where('is_enabled', true)->find((int) config('aero.viral::ai.turbo_connector_id'));
        $account = $gateway->config['account_id'] ?? null;
        $token = $gateway->credentials['secret'] ?? null;
        if (!$account || !$token) {
            throw new RuntimeException('El generador de imágenes no está configurado.');
        }
        $rgb = static fn (string $hex) => ['rgb' => array_map('hexdec', str_split(ltrim($hex, '#'), 2))];
        $input = [
            'prompt' => 'Flat vector logo symbol, icon only, absolutely no text or letters, centered, solid shapes, plain white background. ' . mb_substr($prompt, 0, 700),
            'size'   => '1024x1024',
        ];
        $colors && $input['controls'] = ['colors' => array_map($rgb, $colors), 'background_color' => $rgb('#ffffff')];

        $response = Http::withToken($token)->withHeaders(['cf-aig-gateway-id' => (string) ($gateway->config['gateway_id'] ?? '')])->timeout(150)
            ->post("https://api.cloudflare.com/client/v4/accounts/{$account}/ai/run", ['model' => config('aero.viral::logos.image_model'), 'input' => $input]);
        $url = (string) $response->json('result.result.image', $response->json('result.image'));
        // La dirección la da el proveedor: solo se descarga de su almacenamiento.
        if (!$response->successful() || !preg_match('#^https://[a-z0-9.\-]+\.(r2\.cloudflarestorage\.com|r2\.dev)/#i', $url)) {
            throw new RuntimeException('Recraft no devolvió el símbolo (HTTP ' . $response->status() . ').');
        }
        $file = Http::timeout(60)->withOptions(['allow_redirects' => false])->get($url);
        if (!$file->successful()) {
            throw new RuntimeException('No se pudo descargar el símbolo.');
        }

        return self::trim(self::withoutBackground(SvgSanitizer::clean($file->body())), $workDir);
    }

    /** Quita el rectángulo blanco que cubre todo el lienzo. */
    public static function withoutBackground(string $svg): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($svg, LIBXML_NONET);
        $root = $doc->documentElement;
        $root->removeAttribute('preserveAspectRatio');
        [, , $w, $h] = array_map('floatval', preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')))) + [0, 0, 1, 1];
        foreach (iterator_to_array($doc->getElementsByTagName('*')) as $node) {
            if (!in_array($node->nodeName, ['path', 'rect'], true)) {
                continue;
            }
            $fill = strtolower(str_replace(' ', '', $node->getAttribute('fill')));
            $white = preg_match('/^(#f[a-f0-9]f[a-f0-9]f[a-f0-9]|white|rgb\(2[45]\d,2[45]\d,2[45]\d\))$/', $fill);
            preg_match_all('/-?\d+(?:\.\d+)?/', $node->getAttribute('d'), $n);
            $numbers = array_map('floatval', $n[0]);
            $full = $node->nodeName === 'rect'
                ? (float) $node->getAttribute('width') >= $w * 0.99 && (float) $node->getAttribute('height') >= $h * 0.99
                : $numbers && count($numbers) <= 24 && min($numbers) <= 1 && max($numbers) >= max($w, $h) * 0.99;
            if ($white && $full) {
                $node->parentNode->removeChild($node);
            }
        }

        return $doc->saveXML($root);
    }

    /** Ajusta el viewBox al dibujo, para que el margen del modelo no lo deje diminuto junto al nombre. */
    protected static function trim(string $svg, string $workDir): string
    {
        $size = 512;
        $png = $workDir . '/trim.png';
        LogoRender::page(LogoRender::img($svg, $size, $size), $png, $size, $size);
        $image = imagecreatefrompng($png);
        File::delete($png);
        $x0 = $y0 = $size;
        $x1 = $y1 = -1;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ((imagecolorsforindex($image, imagecolorat($image, $x, $y))['alpha']) < 110) {
                    $x0 = min($x0, $x);
                    $x1 = max($x1, $x);
                    $y0 = min($y0, $y);
                    $y1 = max($y1, $y);
                }
            }
        }
        if ($x1 < 0) {
            throw new RuntimeException('El símbolo llegó vacío.');
        }
        preg_match('/viewBox="([^"]+)"/', $svg, $m);
        [$bx, $by, $bw] = array_map('floatval', preg_split('/[\s,]+/', trim($m[1])));
        $scale = $bw / $size;
        $side = max($x1 - $x0 + 1, $y1 - $y0 + 1) * 1.04;
        $box = [$bx + (($x0 + $x1 + 1) - $side) / 2 * $scale, $by + (($y0 + $y1 + 1) - $side) / 2 * $scale, $side * $scale, $side * $scale];

        return str_replace($m[0], 'viewBox="' . implode(' ', array_map(static fn ($v) => round($v, 1), $box)) . '"', $svg);
    }
}
