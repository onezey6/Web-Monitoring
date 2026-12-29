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

    'drone' => [
        'rtmp_host' => trim((string) env('DRONE_RTMP_HOST', '100.11.3.55')),
        'rtmp_port' => (int) env('DRONE_RTMP_PORT', 1935),
        'rtmp_app' => trim((string) env('DRONE_RTMP_APP', 'drone'), '/'),
        'hls_base_url' => rtrim((string) env('DRONE_HLS_BASE_URL', 'http://100.11.3.55:8888'), '/'),
        'webrtc_base_url' => rtrim((string) env('DRONE_WEBRTC_BASE_URL', 'http://100.11.3.55:8889'), '/'),
        'mediamtx_api_url' => rtrim((string) env('DRONE_MEDIAMTX_API_URL', ''), '/'),
        'auth_secret' => (string) env('DRONE_AUTH_SECRET', ''),
    ],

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
            'bogor.kota' => [
                'name' => 'Dishub Kota Bogor (BSW)',
                'base_url' => 'https://bsw.kotabogor.go.id/',
                'region' => 'Kota Bogor',
            ],
            'surakarta.dishub' => [
                'name' => 'CCRoom Dishub Surakarta (Solo)',
                'base_url' => 'https://ccroom-dishub.surakarta.go.id/',
                'region' => 'Kota Surakarta',
            ],
            'magelang.kota' => [
                'name' => 'Diskominfo Kota Magelang',
                'base_url' => 'https://cctv.magelangkota.go.id/',
                'region' => 'Kota Magelang',
            ],
            'us.wsdot' => [
                'name' => 'USA Washington DOT (WSDOT)',
                'base_url' => 'https://data.wsdot.wa.gov/',
                'region' => 'Amerika Serikat (Washington)',
            ],
            'us.iowa' => [
                'name' => 'USA Iowa DOT (HLS Live)',
                'base_url' => 'https://www.iowadot.gov/',
                'region' => 'Amerika Serikat (Iowa)',
            ],
            'us.511' => [
                'name' => 'USA 511 Multi-State (9 Negara Bagian)',
                'base_url' => 'https://fl511.com/',
                'region' => 'Amerika Serikat',
            ],
            'ca.511' => [
                'name' => 'Kanada 511 (7 Provinsi)',
                'base_url' => 'https://511on.ca/',
                'region' => 'Kanada',
            ],
            'es.dgt' => [
                'name' => 'Spanyol DGT (Dirección General de Tráfico)',
                'base_url' => 'https://nap.dgt.es/',
                'region' => 'Spanyol',
            ],
            'is.vegagerdin' => [
                'name' => 'Islandia Vegagerðin Road Cams',
                'base_url' => 'https://www.vegagerdin.is/',
                'region' => 'Islandia',
            ],
            'fi.digitraffic' => [
                'name' => 'Finlandia Fintraffic Digitraffic',
                'base_url' => 'https://tie.digitraffic.fi/',
                'region' => 'Finlandia',
            ],
            'jp.mlit' => [
                'name' => 'Jepang MLIT River & City Cams (47 Prefektur)',
                'base_url' => 'https://www.river.go.jp/',
                'region' => 'Jepang',
            ],
            'kr.seoul.topis' => [
                'name' => 'Korea Selatan — Seoul TOPIS (HLS Live)',
                'base_url' => 'https://topis.seoul.go.kr/',
                'region' => 'Korea Selatan',
            ],
            'hk.td' => [
                'name' => 'Hong Kong Transport Dept',
                'base_url' => 'https://data.gov.hk/',
                'region' => 'Hong Kong',
            ],
            'nz.nzta' => [
                'name' => 'New Zealand Transport Agency (NZTA)',
                'base_url' => 'https://trafficnz.info/',
                'region' => 'Selandia Baru',
            ],
            'uk.tfl' => [
                'name' => 'London TfL JamCam (UK)',
                'base_url' => 'https://api.tfl.gov.uk/',
                'region' => 'Inggris (London)',
            ],
            'sg.lta' => [
                'name' => 'Singapore LTA Traffic (data.gov.sg)',
                'base_url' => 'https://data.gov.sg/',
                'region' => 'Singapura',
            ],
            'global.worldcams' => [
                'name' => 'World Iconic City Live Webcams',
                'base_url' => 'https://www.youtube.com/',
                'region' => 'Global',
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
