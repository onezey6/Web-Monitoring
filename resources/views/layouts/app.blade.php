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
                        obsidian: '#0A0807',
                        hudcyan: '#FDBA74',
                        hudemerald: '#4FA383',
                        hudcrimson: '#BF6157',
                        cyan: {
                            50: '#FFF7ED',
                            100: '#FFEDD5',
                            200: '#FED7AA',
                            300: '#FDBA74',
                            400: '#FB923C',
                            500: '#EA580C',
                            600: '#C2410C',
                            700: '#9A3412',
                            800: '#7C2D12',
                            900: '#5C1F0D',
                            950: '#2E1006',
                        },
                        slate: {
                            50: '#FAF7F4',
                            100: '#F2ECE6',
                            200: '#E1D7CC',
                            300: '#C5B6A6',
                            400: '#9B8976',
                            500: '#796858',
                            600: '#5D4E42',
                            700: '#443930',
                            800: '#2A221D',
                            900: '#17120F',
                            950: '#0A0807',
                        },
                        amber: {
                            50: '#FBF6EC',
                            100: '#F6EAD2',
                            200: '#ECD5A8',
                            300: '#DFBC7C',
                            400: '#D3A65E',
                            500: '#C08F45',
                            600: '#A57736',
                            700: '#855E2B',
                            800: '#684822',
                            900: '#4C3419',
                            950: '#2A1D0E',
                        },
                        emerald: {
                            50: '#EFF8F3',
                            100: '#D7EFE4',
                            200: '#B0DFCC',
                            300: '#8FD3B8',
                            400: '#6BC0A0',
                            500: '#4FA383',
                            600: '#3E8469',
                            700: '#2F6652',
                            800: '#24503F',
                            900: '#1B3C30',
                            950: '#0E211A',
                        },
                        rose: {
                            50: '#FCF2F1',
                            100: '#F8E1DF',
                            200: '#F0C5C0',
                            300: '#E3A79F',
                            400: '#D48278',
                            500: '#BF6157',
                            600: '#A54B42',
                            700: '#853A33',
                            800: '#6A2F29',
                            900: '#4E231F',
                            950: '#2B1210',
                        },
                        indigo: {
                            50: '#F7F5F4',
                            100: '#EDE9E7',
                            200: '#DAD2CE',
                            300: '#BDB0AA',
                            400: '#9A8A83',
                            500: '#7F6F68',
                            600: '#665852',
                            700: '#4F433E',
                            800: '#382F2B',
                            900: '#241E1B',
                            950: '#120E0C',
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
            background: rgba(20, 16, 13, 0.95);
            color: #F5EDE4;
            border: 1px solid rgba(251, 146, 60, 0.30);
            backdrop-filter: blur(12px);
        }
        .leaflet-container {
            background: #0A0807;
            font-family: 'Space Grotesk', system-ui, sans-serif;
        }
        html.dark #tactical-map.map-style-classic .leaflet-tile-pane {
            filter: invert(100%) hue-rotate(180deg) brightness(92%) contrast(92%) saturate(85%);
        }
        [x-cloak] { display: none !important; }

        .hud-grid-bg {
            background-color: #F1F5F9;
            background-image:
                linear-gradient(to right, rgba(15, 23, 42, 0.05) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(15, 23, 42, 0.05) 1px, transparent 1px);
            background-size: 28px 28px;
        }
        html.dark .hud-grid-bg {
            background-color: #0A0807;
            background-image:
                linear-gradient(to right, rgba(214, 163, 92, 0.04) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(214, 163, 92, 0.04) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .hud-glass {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        html.dark .hud-glass {
            background: rgba(20, 16, 13, 0.94);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(214, 163, 92, 0.08), 0 8px 24px -10px rgba(0, 0, 0, 0.65);
        }

        .hud-card {
            background: rgba(255, 255, 255, 0.96);
        }
        html.dark .hud-card {
            background: linear-gradient(165deg, rgba(26, 20, 16, 0.97) 0%, rgba(12, 9, 7, 0.97) 100%);
            box-shadow: inset 0 1px 0 rgba(214, 163, 92, 0.07), 0 8px 22px -12px rgba(0, 0, 0, 0.7);
        }

        .hud-glow:hover {
            box-shadow: 0 0 18px -6px rgba(234, 88, 12, 0.30);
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
            border-top: 2px solid #9A3412;
            border-left: 2px solid #9A3412;
        }
        .hud-bracket::after {
            bottom: -1px;
            right: -1px;
            border-bottom: 2px solid #9A3412;
            border-right: 2px solid #9A3412;
        }
        html.dark .hud-bracket::before {
            border-top-color: #FB923C;
            border-left-color: #FB923C;
        }
        html.dark .hud-bracket::after {
            border-bottom-color: #FB923C;
            border-right-color: #FB923C;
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
                              radial-gradient(rgba(251,146,60,0.10) 1px, transparent 0);
            background-size: 6px 6px, 10px 10px;
            animation: tvStatic 0.35s steps(4) infinite;
        }
    </style>

</head>
<body class="hud-grid-bg min-h-screen font-sans text-slate-900 dark:text-slate-100 antialiased selection:bg-cyan-500/30">
    @yield('content')
</body>
</html>
