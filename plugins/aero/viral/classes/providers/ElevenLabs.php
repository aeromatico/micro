<?php namespace Aero\Viral\Classes\Providers;

use Aero\Viral\Models\ProviderKey;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cliente mínimo de ElevenLabs: la llave sale siempre de la base de datos (cifrada), nunca del repo. */
class ElevenLabs
{
    public const BASE = 'https://api.elevenlabs.io';

    public function __construct(protected string $key)
    {
    }

    /** Llave activa de la plataforma; los tenants usan esta misma a través de nuestro servicio (créditos). */
    public static function platform(): ?self
    {
        $key = ProviderKey::active('elevenlabs');

        return $key ? new self($key) : null;
    }

    public function voices(int $limit = 100): array
    {
        $voices = [];
        $token = null;
        do {
            $response = Http::timeout(20)->withOptions(['force_ip_resolve' => 'v4'])
                ->withHeaders(['xi-api-key' => $this->key])
                ->get(self::BASE . '/v2/voices', array_filter(['page_size' => min(100, $limit), 'next_page_token' => $token]));

            if ($response->failed()) {
                throw new RuntimeException($response->json('detail.message') ?? ('ElevenLabs respondió ' . $response->status() . '.'));
            }
            $voices = array_merge($voices, $response->json('voices', []));
            $token = $response->json('has_more') ? $response->json('next_page_token') : null;
        } while ($token && count($voices) < $limit);

        return collect($voices)->map(fn ($v) => [
            'id' => $v['voice_id'], 'name' => $v['name'], 'category' => $v['category'] ?? null,
            'gender' => $v['labels']['gender'] ?? null, 'preview_url' => $v['preview_url'] ?? null,
            'language' => $v['labels']['language'] ?? null, 'accent' => $v['labels']['accent'] ?? null,
        ])->all();
    }

    /** Locución en mp3 (binario) de un texto con la voz indicada. */
    public function speak(string $voiceId, string $text, string $model = 'eleven_multilingual_v2', array $settings = []): string
    {
        $response = Http::timeout(120)->withOptions(['force_ip_resolve' => 'v4'])->withHeaders(['xi-api-key' => $this->key])
            ->post(self::BASE . '/v1/text-to-speech/' . $voiceId . '?output_format=mp3_44100_128', [
                'text' => $text, 'model_id' => $model,
            ] + ($settings ? ['voice_settings' => $settings] : []));

        if ($response->failed()) {
            throw new RuntimeException($response->json('detail.message') ?? ('ElevenLabs respondió ' . $response->status() . '.'));
        }

        return $response->body();
    }

    public function test(): int
    {
        return count($this->voices(1));
    }
}
