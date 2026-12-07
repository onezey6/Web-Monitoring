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
                        obsidian: '#05080F',
                        hudcyan: '#00F0FF',
                        hudemerald: '#10B981',
                        hudcrimson: '#EF4444',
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
            background: rgba(11, 18, 32, 0.94);
            color: #f1f5f9;
            border: 1px solid rgba(0, 240, 255, 0.35);
            backdrop-filter: blur(12px);
        }
        .leaflet-container {
            background: #05080F;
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
            background-color: #05080F;
            background-image:
                linear-gradient(to right, rgba(0, 240, 255, 0.045) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(0, 240, 255, 0.045) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .hud-glass {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        html.dark .hud-glass {
            background: rgba(10, 17, 32, 0.92);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(0, 240, 255, 0.08), 0 8px 24px -10px rgba(0, 0, 0, 0.65);
        }

        .hud-card {
            background: rgba(255, 255, 255, 0.96);
        }
        html.dark .hud-card {
            background: linear-gradient(165deg, rgba(13, 22, 40, 0.96) 0%, rgba(7, 12, 24, 0.96) 100%);
            box-shadow: inset 0 1px 0 rgba(0, 240, 255, 0.08), 0 8px 22px -12px rgba(0, 0, 0, 0.7);
        }

        .hud-glow:hover {
            box-shadow: 0 0 18px -6px rgba(0, 240, 255, 0.35);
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
            border-top: 2px solid #0284C7;
            border-left: 2px solid #0284C7;
        }
        .hud-bracket::after {
            bottom: -1px;
            right: -1px;
            border-bottom: 2px solid #0284C7;
            border-right: 2px solid #0284C7;
        }
        html.dark .hud-bracket::before {
            border-top-color: #00F0FF;
            border-left-color: #00F0FF;
        }
        html.dark .hud-bracket::after {
            border-bottom-color: #00F0FF;
            border-right-color: #00F0FF;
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
                              radial-gradient(rgba(0,240,255,0.12) 1px, transparent 0);
            background-size: 6px 6px, 10px 10px;
            animation: tvStatic 0.35s steps(4) infinite;
        }
    </style>

    @if (request()->query('theme') === 'phosphor')
    <style id="phosphor-preview">
        /* force dark surface regardless of theme toggle */
        body, .hud-grid-bg { background-color: #040705 !important; color: #C9F7D8 !important; }
        .hud-glass { background: rgba(6, 13, 9, .93) !important; }
        .hud-card { background: linear-gradient(165deg, rgba(8, 18, 12, .97), rgba(4, 10, 7, .97)) !important; }
        [class*="bg-white"], [class*="bg-slate-50"], [class*="bg-slate-100"] { background-color: #07150D !important; }
        [class*="text-slate-900"], [class*="text-slate-800"], [class*="text-slate-700"] { color: #C9F7D8 !important; }
        [class*="text-slate-600"] { color: #6FA37F !important; }
        [class*="border-slate-200"], [class*="border-slate-300"] { border-color: #14351F !important; }

        html.dark body { background-color: #040705 !important; }
        html.dark .hud-grid-bg {
            background-color: #040705 !important;
            background-image:
                linear-gradient(to right, rgba(74, 222, 128, .05) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(74, 222, 128, .05) 1px, transparent 1px) !important;
        }
        html.dark .hud-glass {
            background: rgba(6, 13, 9, .93) !important;
            box-shadow: inset 0 1px 0 rgba(74, 222, 128, .10), 0 8px 24px -10px rgba(0, 0, 0, .7) !important;
        }
        html.dark .hud-card {
            background: linear-gradient(165deg, rgba(8, 18, 12, .97), rgba(4, 10, 7, .97)) !important;
        }
        html.dark .hud-bracket::before { border-top-color: #4ADE80 !important; border-left-color: #4ADE80 !important; }
        html.dark .hud-bracket::after { border-bottom-color: #4ADE80 !important; border-right-color: #4ADE80 !important; }

        [class*="text-cyan-"] { color: #4ADE80 !important; }
        [class*="text-slate-100"], [class*="text-slate-200"], [class*="text-slate-300"] { color: #C9F7D8 !important; }
        [class*="text-slate-400"] { color: #6FA37F !important; }
        [class*="text-slate-500"] { color: #54805F !important; }

        [class*="border-cyan-"] { border-color: rgba(74, 222, 128, .35) !important; }
        [class*="border-slate-800"], [class*="border-slate-700"] { border-color: #14351F !important; }

        [class~="bg-cyan-500"], [class~="bg-cyan-600"], [class~="bg-cyan-400"] { background-color: #22C55E !important; color: #04140A !important; }
        [class*="bg-cyan-500/1"], [class*="bg-cyan-500/2"], [class*="bg-cyan-500/0"] { background-color: rgba(74, 222, 128, .14) !important; }
        [class*="bg-cyan-400/1"], [class*="bg-cyan-400/2"] { background-color: rgba(74, 222, 128, .10) !important; }

        html.dark [class*="dark:bg-slate-950"] { background-color: #04100A !important; }
        html.dark [class*="dark:bg-slate-900"] { background-color: #07150D !important; }
        html.dark [class*="dark:bg-slate-800"] { background-color: #0B1F14 !important; }
        html.dark [class*="dark:bg-[#050B18]"] { background-color: #04100A !important; }

        [class*="from-cyan-"] { --tw-gradient-from: #4ADE80 !important; }
        [class*="to-cyan-"] { --tw-gradient-to: #22C55E !important; }

        [class~="bg-amber-500"] { background-color: #4ADE80 !important; color: #04140A !important; }

        /* login page specifics */
        [stroke="#22D3EE"] { stroke: #4ADE80 !important; }
        [stroke="#67E8F9"] { stroke: #9BF6B0 !important; }
        [stroke="#34D399"] { stroke: #22C55E !important; }
        [fill="#071122"] { fill: #04120A !important; }
        [stop-color="#22D3EE"] { stop-color: #4ADE80 !important; }
        [stop-color="#67E8F9"] { stop-color: #9BF6B0 !important; }
        [stop-color="#34D399"] { stop-color: #86EFAC !important; }
        [stop-color="#0E7490"] { stop-color: #166534 !important; }
        [stop-color="#083344"] { stop-color: #052E16 !important; }
        [stop-color="#020617"] { stop-color: #03130A !important; }
        canvas { filter: hue-rotate(-46deg) saturate(.85); }
    </style>
    @endif
</head>
<body class="hud-grid-bg min-h-screen font-sans text-slate-900 dark:text-slate-100 antialiased selection:bg-cyan-500/30">
    @yield('content')
</body>
</html>
