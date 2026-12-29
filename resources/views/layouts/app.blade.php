<!DOCTYPE html>
<html lang="id" class="dark" x-data="{ theme: localStorage.getItem('cctv_theme') || '{{ $initialTheme ?? 'dark' }}' }" :class="theme === 'dark' ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CCTV Command Center')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=7">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=7">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=7">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=7">
    <meta name="theme-color" content="#050D09">

    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">

    <script src="{{ asset('js/tailwindcss-3.4.17.js') }}"></script>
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
                        obsidian: '#040705',
                        hudcyan: '#4ADE80',
                        hudemerald: '#10B981',
                        hudcrimson: '#EF4444',
                        cyan: {
                            50: '#ECFDF3',
                            100: '#D1FAE0',
                            200: '#A7F3C6',
                            300: '#6EE7A8',
                            400: '#4ADE80',
                            500: '#22C55E',
                            600: '#16A34A',
                            700: '#15803D',
                            800: '#166534',
                            900: '#14532D',
                            950: '#052E16',
                        },
                        slate: {
                            50: '#F5F9F6',
                            100: '#E9F1EB',
                            200: '#D2E1D7',
                            300: '#AEC6B7',
                            400: '#86A492',
                            500: '#688873',
                            600: '#526E5D',
                            700: '#3F5749',
                            800: '#2A3B31',
                            900: '#182520',
                            950: '#0A120D',
                        },
                    },
                },
            },
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
    @unless(request()->routeIs('login'))
        <script defer src="https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js" integrity="sha384-R2JqybiEexSXz60H6Zz28MdsqWWnMQlP+NDb7nIhDHWxx6sM7Otw7OWCq9EBCPsz" crossorigin="anonymous"></script>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" integrity="sha384-pmjIAcz2bAn0xukfxADbZIb3t8oRT9Sv0rvO+BR5Csr6Dhqq+nZs59P0pPKQJkEV" crossorigin="anonymous">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" integrity="sha384-wgw+aLYNQ7dlhK47ZPK7FRACiq7ROZwgFNg0m04avm4CaXS+Z9Y7nMu8yNjBKYC+" crossorigin="anonymous">
        <script defer src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" integrity="sha384-eXVCORTRlv4FUUgS/xmOyr66XBVraen8ATNLMESp92FKXLAMiKkerixTiBvXriZr" crossorigin="anonymous"></script>
    @endunless

    <style>
        .leaflet-popup-content-wrapper, .leaflet-popup-tip {
            background: rgba(6, 13, 9, 0.95);
            color: #E6FFF0;
            border: 1px solid rgba(74, 222, 128, 0.35);
            backdrop-filter: blur(12px);
        }
        .leaflet-container {
            background: #040705;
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
            background-color: #040705;
            background-image:
                linear-gradient(to right, rgba(74, 222, 128, 0.05) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(74, 222, 128, 0.05) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .hud-glass {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        html.dark .hud-glass {
            background: rgba(6, 13, 9, 0.93);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(74, 222, 128, 0.10), 0 8px 24px -10px rgba(0, 0, 0, 0.65);
        }

        .hud-card {
            background: rgba(255, 255, 255, 0.96);
        }
        html.dark .hud-card {
            background: linear-gradient(165deg, rgba(8, 18, 12, 0.96) 0%, rgba(4, 10, 7, 0.96) 100%);
            box-shadow: inset 0 1px 0 rgba(74, 222, 128, 0.10), 0 8px 22px -12px rgba(0, 0, 0, 0.7);
        }

        .hud-glow:hover {
            box-shadow: 0 0 18px -6px rgba(74, 222, 128, 0.35);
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
            border-top: 2px solid #16A34A;
            border-left: 2px solid #16A34A;
        }
        .hud-bracket::after {
            bottom: -1px;
            right: -1px;
            border-bottom: 2px solid #16A34A;
            border-right: 2px solid #16A34A;
        }
        html.dark .hud-bracket::before {
            border-top-color: #4ADE80;
            border-left-color: #4ADE80;
        }
        html.dark .hud-bracket::after {
            border-bottom-color: #4ADE80;
            border-right-color: #4ADE80;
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
                              radial-gradient(rgba(74,222,128,0.12) 1px, transparent 0);
            background-size: 6px 6px, 10px 10px;
            animation: tvStatic 0.35s steps(4) infinite;
        }
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        html, body {
            overflow-x: clip;
        }
    </style>

</head>
<body class="hud-grid-bg min-h-screen font-sans text-slate-900 dark:text-slate-100 antialiased selection:bg-cyan-500/30">
    @yield('content')
</body>
</html>
