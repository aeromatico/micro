<?php namespace Aero\Viral\Classes;

use Aero\Connector\Classes\AiResponseText;
use Aero\Connector\Classes\ConnectorClient;
use Aero\Connector\Models\Connector;
use RuntimeException;

/**
 * La IA de todo el tema viral, en dos modos.
 * normal: el conector «Viral · DeepSeek»; el modelo es el que tenga puesto ese conector.
 * turbo:  Claude Sonnet por el gateway.
 */
class ViralAi
{
    public const MODES = ['normal', 'turbo'];

    public static function mode($value): string
    {
        return in_array($value, self::MODES, true) ? $value : 'normal';
    }

    /** @param callable|null $onText recibe el texto acumulado mientras la IA escribe */
    public static function ask(string $mode, array $messages, int $maxTokens = 24000, int $timeout = 280, ?callable $onText = null): string
    {
        $payload = ['messages' => $messages, 'max_tokens' => $maxTokens, 'timeout' => $timeout] + ($onText ? ['on_text' => $onText] : []);
        if (self::mode($mode) === 'turbo') {
            $connector = self::platform()->find((int) config('aero.viral::ai.turbo_connector_id'))
                ?? throw new RuntimeException('El modo turbo no está disponible.');
            $payload['model'] = (string) config('aero.viral::ai.turbo_model');
        } else {
            $connector = self::normalConnector();
            // DeepSeek razonando puede gastar todo el límite de salida y no entregar nada (probado al dibujar SVG).
            if (str_contains((string) $connector->base_url, 'api.deepseek.com')) {
                $payload['thinking'] = ['type' => 'disabled'];
            }
        }

        $response = (new ConnectorClient)->send($connector, $payload);

        return AiResponseText::extract($connector, $response)
            ?? throw new RuntimeException('La IA no respondió: ' . mb_substr((string) ($response->body['error']['message'] ?? $response->error), 0, 200));
    }

    protected static function platform()
    {
        return Connector::whereNull('owner_type')->where('is_enabled', true);
    }

    protected static function normalConnector(): Connector
    {
        $connector = self::platform()->where('name', config('aero.viral::ai.normal_connector'))->first()
            ?? throw new RuntimeException('Falta el conector de IA de viral.');

        // Mientras no tenga llave propia usa la de otro conector de DeepSeek de la plataforma (solo en memoria).
        if (empty($connector->credentials['api_key'])) {
            $other = self::platform()->where('id', '!=', $connector->id)->get()
                ->first(static fn ($c) => str_contains((string) $c->base_url, 'api.deepseek.com') && !empty($c->credentials['api_key']))
                ?? throw new RuntimeException('El conector de IA de viral no tiene llave.');
            $connector->credentials = $other->credentials;
        }

        return $connector;
    }
}
