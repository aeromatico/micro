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
    'videos' => [
        // Moneda y precio se editan en el panel: Créditos → Acciones → viral.video.
        'action' => 'viral.video',
        // Cantidades de videos que se ofrecen al recargar.
        'packs'  => [1, 5, 10],
    ],
];
