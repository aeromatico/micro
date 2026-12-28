<?php

return [
    'logos' => [
        // ChatGPT por el conector «AI Gateway»; dibuja y revisa el SVG.
        'connector_id' => (int) env('VIRAL_LOGOS_CONNECTOR', 27),
        'model' => env('VIRAL_LOGOS_MODEL', 'openai/gpt-5.5'),
        'free_per_account' => (int) env('VIRAL_LOGOS_FREE', 0),
    ],
    'videos' => [
        // Moneda y precio se editan en el panel: Créditos → Acciones → viral.video.
        'action' => 'viral.video',
        // Cantidades de videos que se ofrecen al recargar.
        'packs'  => [1, 5, 10],
    ],
];
