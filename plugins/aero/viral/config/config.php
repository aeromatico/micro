<?php

return [
    'ai' => [
        // Modo normal: el conector propio de viral (su modelo se cambia en el panel). Turbo: Claude por el gateway.
        'normal_connector' => env('VIRAL_AI_CONNECTOR', 'Viral · DeepSeek'),
        'turbo_connector_id' => (int) env('VIRAL_AI_TURBO_CONNECTOR', 27),
        'turbo_model' => env('VIRAL_AI_TURBO_MODEL', 'anthropic/claude-sonnet-5-6'),
    ],
    'logos' => [
        // Modelo de Cloudflare AI Gateway que dibuja los símbolos en vector (US$ 0,08 por propuesta).
        'image_model' => env('VIRAL_LOGOS_IMAGE_MODEL', 'recraft/recraftv4-1-vector'),
    ],
    'ads' => [
        // Imágenes de OpenAI por Cloudflare AI Gateway, según el modo.
        'normal' => ['model' => env('VIRAL_ADS_MODEL', 'openai/gpt-image-2.6-flare'), 'quality' => env('VIRAL_ADS_QUALITY', 'medium')],
        'turbo'  => ['model' => env('VIRAL_ADS_TURBO_MODEL', 'openai/gpt-image-2.6-sunburst'), 'quality' => env('VIRAL_ADS_TURBO_QUALITY', 'high')],
    ],
    'credits' => [
        // Montos en Bs de /creditos y mínimo del monto libre. El máximo es el de Créditos (10 veces su mayor monto).
        'amounts' => [20, 50, 100, 250, 500, 1000],
        'min'     => 10,
    ],
    'videos' => [
        // Moneda y precio se editan en el panel: Créditos → Acciones → viral.video.
        'action' => 'viral.video',
        // Cantidades de videos que se ofrecen al recargar.
        'packs'  => [1, 5, 10],
    ],
];
