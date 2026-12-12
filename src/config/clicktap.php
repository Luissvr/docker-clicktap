<?php

return [
    'media_disk' => env('CLICKTAP_MEDIA_DISK', 'public'),
    'local_catalog' => env('CLICKTAP_LOCAL_CATALOG', false),
    'sync_cache_store' => env('CLICKTAP_SYNC_CACHE_STORE', 'file'),
    'publication_store' => env('CLICKTAP_PUBLICATION_STORE', 'publications'),
    'performance_logging' => env('CLICKTAP_PERFORMANCE_LOGGING', false),
    'contabilidad' => [
        // Tasas referenciales: confirmar con el contador. La retención de honorarios sube cada año (Ley 21.133).
        'iva' => 19,
        'ppm_tasa' => env('CLICKTAP_PPM_TASA'),
        'retencion_honorarios' => [2025 => 14.5, 2026 => 15.25, 2027 => 16, 2028 => 17],
        'inicio_actividades' => env('CLICKTAP_INICIO_ACTIVIDADES'),
        'dias_para_vencer' => 30,
        'disco_adjuntos' => env('CLICKTAP_CONTABILIDAD_DISCO', 'local'),
    ],
    'publication_slugs' => null,
    'sync_interval_seconds' => 1200,
    'research' => [
        'default_city' => env('CLICKTAP_RESEARCH_CITY', 'Concepción'),
    ],
];
