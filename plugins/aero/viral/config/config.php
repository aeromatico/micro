<?php

return [
    'videos' => [
        // Videos que puede generar cada cuenta mientras no haya créditos. Cada uno cuesta voz, IA y servidor.
        'free_per_account' => (int) env('VIRAL_VIDEOS_FREE', 0),
        // Ids de usuarios del sitio (RainLab) sin límite, separados por coma.
        'unlimited_users' => array_filter(array_map('intval', explode(',', (string) env('VIRAL_VIDEOS_UNLIMITED', '')))),
    ],
];
