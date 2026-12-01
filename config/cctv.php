<?php

return [
    'admin' => [
        'name' => env('ADMIN_NAME', 'Command Center Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'operator' => [
        'name' => env('OPERATOR_NAME'),
        'email' => env('OPERATOR_EMAIL', 'operator@cctv-command.local'),
        'password' => env('OPERATOR_PASSWORD'),
    ],

    'viewer' => [
        'name' => env('VIEWER_NAME', 'viewer'),
        'email' => env('VIEWER_EMAIL', 'viewer@cctv-command.local'),
        'password' => env('VIEWER_PASSWORD', 'viewer123'),
    ],

    'go2rtc_base_url' => rtrim((string) env('GO2RTC_BASE_URL', 'http://localhost:1984'), '/'),

    'sync' => [
        'timeout' => (int) env('CCTV_SYNC_TIMEOUT', 6),
        'user_agent' => env(
            'CCTV_USER_AGENT',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'
        ),
        'portals' => [
            'rtrw.site' => [
                'name' => 'RT/RW Site',
                'base_url' => 'https://rtrw.site',
                'region' => 'Indonesia',
            ],
            'jakcctv' => [
                'name' => 'JakCCTV Jakarta',
                'base_url' => 'https://jakcctv.jakarta.go.id/publik',
                'region' => 'Jakarta',
            ],
            'matanya.batam' => [
                'name' => 'Matanya Batam',
                'base_url' => 'https://matanya.batam.go.id',
                'region' => 'Batam',
            ],
            'cctvnusantara' => [
                'name' => 'CCTV Nusantara',
                'base_url' => 'https://cctvnusantara.com',
                'region' => 'Nusantara',
            ],
            'trafik.live' => [
                'name' => 'Trafik.live Jakarta',
                'base_url' => 'https://trafik.live/cctv/jakarta',
                'region' => 'Jakarta',
            ],
            'malangkota' => [
                'name' => 'CCTV Kota Malang',
                'base_url' => 'https://cctv.malangkota.go.id/sebaran-cctv',
                'region' => 'Kota Malang',
            ],
            'pelindung.bandung' => [
                'name' => 'Pelindung Kota Bandung',
                'base_url' => 'https://pelindung.bandung.go.id/',
                'region' => 'Kota Bandung',
            ],
        ],
    ],

    'proxy' => [
        'timeout' => (int) env('CCTV_PROXY_TIMEOUT', 15),
        'allowed_schemes' => ['http', 'https'],
    ],

    'deduplication' => [
        'merge_distinct_urls' => (bool) env('CCTV_MERGE_DISTINCT_URLS', false),
        'similarity_threshold' => 85.0,
        'gps_radius_meters' => 50.0,
    ],
];
