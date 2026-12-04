<!DOCTYPE html>
<html lang="id" class="dark" x-data="{ theme: localStorage.getItem('cctv_theme') || '{{ $initialTheme ?? 'dark' }}' }" :class="theme === 'dark' ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CCTV Command Center')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Space Grotesk', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'],
                    },
                    colors: {
                        obsidian: '#0A0A0C',
                        hudcyan: '#FF8A3D',
                        hudemerald: '#10B981',
                        hudcrimson: '#EF4444',
                        ember: {
                            50: '#FFF6EE',
                            100: '#FFEBDD',
                            200: '#FFD4B8',
                            300: '#FFC59B',
                            400: '#FFA366',
                            500: '#FF8A3D',
                            600: '#F2762A',
                            700: '#C95E1F',
                            800: '#8F4214',
                            900: '#5C2A0C',
                            950: '#2A1406',
                        },
                        orange: {
                            50: '#FFF6EE',
                            100: '#FFEBDD',
                            200: '#FFD4B8',
                            300: '#FFC59B',
                            400: '#FFA366',
                            500: '#FF8A3D',
                            600: '#F2762A',
                            700: '#C95E1F',
                            800: '#8F4214',
                            900: '#5C2A0C',
                            950: '#2A1406',
                        },
                        slate: {
                            50: '#F7F5F1',
                            100: '#EDEAE3',
                            200: '#D8D3C9',
                            300: '#B7B1A5',
                            400: '#8B877E',
                            500: '#6E6A62',
                            600: '#55524C',
                            700: '#3A3833',
                            800: '#232329',
                            900: '#151519',
                            950: '#0A0A0C',
                        },
                    },
                },
            },
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    @unless(request()->routeIs('login'))
        <script defer src="https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js"></script>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" crossorigin="">
        <script defer src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
        <script defer src="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>
    @endunless

    <style>
        .leaflet-popup-content-wrapper, .leaflet-popup-tip {
            background: rgba(16, 16, 19, 0.94);
            color: #EDEAE3;
            border: 1px solid rgba(255, 138, 61, 0.35);
            backdrop-filter: blur(12px);
        }
        .leaflet-container {
            background: #0A0A0C;
            font-family: 'Space Grotesk', system-ui, sans-serif;
        }
        html.dark #tactical-map.map-style-classic .leaflet-tile-pane {
            filter: invert(100%) hue-rotate(180deg) brightness(92%) contrast(92%) saturate(85%);
        }
        [x-cloak] { display: none !important; }

        .hud-grid-bg {
            background-color: #F7F5F1;
            background-image:
                linear-gradient(to right, rgba(35, 35, 41, 0.05) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(35, 35, 41, 0.05) 1px, transparent 1px);
            background-size: 28px 28px;
        }
        html.dark .hud-grid-bg {
            background-color: #0A0A0C;
            background-image:
                linear-gradient(to right, rgba(255, 255, 255, 0.022) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(255, 255, 255, 0.022) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .hud-glass {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        html.dark .hud-glass {
            background: rgba(12, 12, 15, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(255, 138, 61, 0.08), 0 8px 24px -10px rgba(0, 0, 0, 0.65);
        }

        .hud-card {
            background: rgba(255, 255, 255, 0.96);
        }
        html.dark .hud-card {
            background: linear-gradient(165deg, rgba(16, 16, 19, 0.96) 0%, rgba(10, 10, 12, 0.96) 100%);
            box-shadow: inset 0 1px 0 rgba(255, 138, 61, 0.08), 0 8px 22px -12px rgba(0, 0, 0, 0.7);
        }

        .hud-glow:hover {
            box-shadow: 0 0 18px -6px rgba(255, 138, 61, 0.35);
        }

        .hud-bracket {
            position: relative;
        }
        .hud-bracket::before,
        .hud-bracket::after {
            content: '';
            position: absolute;
            width: 10px;
            height: 10px;
            pointer-events: none;
            transition: border-color 0.2s ease;
        }
        .hud-bracket::before {
            top: -1px;
            left: -1px;
            border-top: 2px solid #F2762A;
            border-left: 2px solid #F2762A;
        }
        .hud-bracket::after {
            bottom: -1px;
            right: -1px;
            border-bottom: 2px solid #F2762A;
            border-right: 2px solid #F2762A;
        }
        html.dark .hud-bracket::before {
            border-top-color: #FF8A3D;
            border-left-color: #FF8A3D;
        }
        html.dark .hud-bracket::after {
            border-bottom-color: #FF8A3D;
            border-right-color: #FF8A3D;
        }

        @keyframes tvStatic {
            0% { background-position: 0 0; }
            25% { background-position: -20px 15px; }
            50% { background-position: 15px -25px; }
            75% { background-position: -10px -10px; }
            100% { background-position: 25px 20px; }
        }
        .tv-static {
            background-image: radial-gradient(rgba(255,255,255,0.16) 1px, transparent 0),
                              radial-gradient(rgba(255,138,61,0.12) 1px, transparent 0);
            background-size: 6px 6px, 10px 10px;
            animation: tvStatic 0.35s steps(4) infinite;
        }
    </style>
</head>
<body class="hud-grid-bg min-h-screen font-sans text-slate-900 dark:text-slate-100 antialiased selection:bg-orange-500/30">
    @yield('content')
</body>
</html>
