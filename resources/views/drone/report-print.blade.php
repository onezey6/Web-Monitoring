<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $report->report_number }} — Laporan Situasi Udara</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=7">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=7">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=7">
    <script src="{{ asset('js/tailwindcss-3.4.17.js') }}"></script>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #FFFFFF !important; }
            .sheet { box-shadow: none !important; border: none !important; margin: 0 !important; padding: 0 !important; max-width: none !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 antialiased py-6 px-3 sm:px-6">
    @php
        $observedWib = ($report->observed_at ?? $report->created_at)?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB';
        $statusMap = [
            'KONDUSIF' => ['label' => 'KONDUSIF', 'cls' => 'bg-emerald-100 text-emerald-800 border-emerald-300'],
            'RAMAI_TERKENDALI' => ['label' => 'RAMAI TERKENDALI', 'cls' => 'bg-amber-100 text-amber-800 border-amber-300'],
            'SIAGA_PADAT' => ['label' => 'SIAGA KEPADATAN TINGGI', 'cls' => 'bg-orange-100 text-orange-800 border-orange-300'],
            'DARURAT' => ['label' => 'DARURAT / PRIORITAS', 'cls' => 'bg-rose-100 text-rose-800 border-rose-300'],
        ];
        $statusMeta = $statusMap[$report->situation_status] ?? $statusMap['KONDUSIF'];
        $dur = (int) $report->monitoring_duration_seconds;
        $durText = $dur >= 3600
            ? sprintf('%dj %dm %dd', floor($dur / 3600), floor(($dur % 3600) / 60), $dur % 60)
            : ($dur >= 60 ? sprintf('%dm %dd', floor($dur / 60), $dur % 60) : "{$dur} detik");
        $coordsText = ($report->latitude !== null && $report->longitude !== null)
            ? number_format((float) $report->latitude, 6) . ', ' . number_format((float) $report->longitude, 6)
            : '-';

        $waLines = [
            '*LAPORAN SITUASI PEMANTAUAN UDARA (SITREP)*',
            'No: `' . $report->report_number . '`',
            'Waktu: ' . $observedWib,
            'Status: *' . $statusMeta['label'] . '*',
            '',
            '*Detail Operasi:*',
            '• Judul: ' . $report->title,
            '• Unit Drone: ' . ($report->drone?->drone_code ?? '-') . ' (' . ($report->drone?->name ?? '-') . ')',
            '• Pilot: ' . ($report->pilot_name ?: '-'),
            '• Sektor / Lokasi: ' . ($report->sector_mission ?: '-'),
            '• Koordinat GPS: ' . $coordsText,
            '',
            '*Hasil Analisa AI Real-Time:*',
            '• Puncak Kerumunan: *' . $report->people_peak . ' orang* (rata-rata ' . $report->people_avg . ' orang, terkini ' . $report->people_current . ' orang)',
            '• Puncak Kendaraan: *' . $report->vehicles_peak . ' unit* (terkini ' . $report->vehicles_current . ' unit)',
            '• Peringatan Keramaian Terpicu: ' . $report->crowd_alerts_count . 'x',
            '• Durasi Pantauan: ' . $durText,
            '',
            '*Uraian Situasi:*',
            $report->summary_narrative,
        ];
        if (! empty($report->recommendations)) {
            $waLines[] = '';
            $waLines[] = '*Rekomendasi / Tindak Lanjut:*';
            $waLines[] = $report->recommendations;
        }
        $waText = implode("\n", $waLines);
    @endphp

    {{-- Action Bar (Hidden When Printing/PDF) --}}
    <div class="no-print max-w-4xl mx-auto mb-4 flex flex-wrap items-center justify-between gap-2 bg-slate-900 text-white rounded-xl px-4 py-3 shadow-lg">
        <div class="text-xs font-mono">
            <span class="text-amber-400 font-bold">{{ $report->report_number }}</span>
            <span class="text-slate-400 ml-2">Siap Cetak A4 / Simpan PDF &amp; WhatsApp</span>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-mono">
            <button type="button" onclick="copyWaReport()" id="waBtn"
                    class="px-3 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold cursor-pointer">
                Salin Format WhatsApp
            </button>
            <button type="button" onclick="window.print()"
                    class="px-3 py-1.5 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold cursor-pointer">
                Cetak / Simpan PDF
            </button>
            <a href="{{ route('drone.index') }}"
               class="px-3 py-1.5 rounded-lg border border-slate-700 hover:border-slate-500 text-slate-200">
                Kembali
            </a>
        </div>
    </div>

    {{-- Official A4 Report Sheet --}}
    <article class="sheet max-w-4xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-xl p-6 sm:p-10 space-y-6">
        {{-- Formal Kop / Header --}}
        <header class="border-b-2 border-slate-900 pb-4 flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <img src="{{ asset('images/monitorbos-emblem.svg') }}?v=7" alt="Logo MONITORBOS" class="w-12 h-12 shrink-0 mt-0.5">
                <div>
                    <div class="text-xs font-mono uppercase tracking-widest text-slate-500 font-semibold">MonitorBos Aerial Command Center</div>
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-950 mt-1">LAPORAN SITUASI PEMANTAUAN UDARA</h1>
                    <p class="text-sm font-medium text-slate-700 mt-0.5">{{ $report->title }}</p>
                </div>
            </div>
            <div class="text-left sm:text-right space-y-1.5">
                <div class="font-mono text-xs font-bold text-slate-800">{{ $report->report_number }}</div>
                <div>
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold border {{ $statusMeta['cls'] }}">
                        STATUS: {{ $statusMeta['label'] }}
                    </span>
                </div>
                <div class="text-xs text-slate-500 font-mono">{{ $observedWib }}</div>
            </div>
        </header>

        {{-- Mission Metadata Table --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs border border-slate-200 rounded-xl p-4 bg-slate-50/70">
            <div class="space-y-1.5">
                <div class="flex justify-between gap-2"><span class="text-slate-500">Unit Drone:</span><span class="font-semibold text-right">{{ $report->drone?->drone_code }} · {{ $report->drone?->name }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Model Pesawat:</span><span class="font-medium text-right">{{ $report->drone?->drone_model ?? '-' }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Pilot Lapangan:</span><span class="font-medium text-right">{{ $report->pilot_name ?: '-' }}</span></div>
            </div>
            <div class="space-y-1.5">
                <div class="flex justify-between gap-2"><span class="text-slate-500">Sektor / Lokasi:</span><span class="font-semibold text-right">{{ $report->sector_mission ?: '-' }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Koordinat GPS:</span><span class="font-mono text-right">{{ $coordsText }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">Durasi Analisa / Pelapor:</span><span class="font-medium text-right">{{ $durText }} · {{ $report->user?->name ?? 'Operator' }}</span></div>
            </div>
        </section>

        {{-- AI Analytics Summary KPI --}}
        <section>
            <h2 class="text-xs font-mono font-bold uppercase tracking-wider text-slate-500 mb-2.5">Ringkasan Analisa Visual AI</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="rounded-xl border border-slate-200 p-3.5 bg-white">
                    <div class="text-xs text-slate-500">Puncak Orang</div>
                    <div class="text-2xl font-bold text-slate-950 mt-0.5 tabular-nums">{{ $report->people_peak }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Rata-rata {{ $report->people_avg }} · Saat ini {{ $report->people_current }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3.5 bg-white">
                    <div class="text-xs text-slate-500">Puncak Kendaraan</div>
                    <div class="text-2xl font-bold text-slate-950 mt-0.5 tabular-nums">{{ $report->vehicles_peak }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Terkini {{ $report->vehicles_current }} unit</div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3.5 bg-white">
                    <div class="text-xs text-slate-500">Alert Keramaian</div>
                    <div class="text-2xl font-bold {{ $report->crowd_alerts_count > 0 ? 'text-rose-600' : 'text-emerald-700' }} mt-0.5 tabular-nums">{{ $report->crowd_alerts_count }}x</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Mode: {{ strtoupper($report->ai_mode) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3.5 bg-white">
                    <div class="text-xs text-slate-500">Thermal Hotspot</div>
                    <div class="text-2xl font-bold text-amber-700 mt-0.5 tabular-nums">{{ $report->hotspots_peak }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Titik panas puncak</div>
                </div>
            </div>
        </section>

        {{-- Situation Narrative --}}
        <section class="space-y-2">
            <h2 class="text-xs font-mono font-bold uppercase tracking-wider text-slate-500">Uraian Situasi &amp; Analisa Lapangan</h2>
            <div class="rounded-xl border border-slate-200 p-4 text-sm leading-relaxed text-slate-800 whitespace-pre-line bg-white">{{ $report->summary_narrative }}</div>
        </section>

        @if(! empty($report->recommendations))
        <section class="space-y-2">
            <h2 class="text-xs font-mono font-bold uppercase tracking-wider text-slate-500">Rekomendasi / Tindak Lanjut</h2>
            <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 text-sm leading-relaxed text-slate-800 whitespace-pre-line">{{ $report->recommendations }}</div>
        </section>
        @endif

        {{-- Visual AI Evidence Snapshots --}}
        @if(count($evidenceUrls) > 0)
        <section class="space-y-2.5">
            <h2 class="text-xs font-mono font-bold uppercase tracking-wider text-slate-500">Lampiran Bukti Visual Udara ({{ count($evidenceUrls) }} Foto)</h2>
            <div class="grid grid-cols-1 {{ count($evidenceUrls) > 1 ? 'sm:grid-cols-2' : '' }} gap-3">
                @foreach($evidenceUrls as $idx => $url)
                    <figure class="rounded-xl overflow-hidden border border-slate-200 bg-slate-950">
                        <img src="{{ $url }}" alt="Bukti Visual {{ $idx + 1 }}" class="w-full h-auto block">
                        <figcaption class="px-3 py-1.5 bg-slate-100 text-[11px] font-mono text-slate-600 border-t border-slate-200">
                            Lampiran #{{ $idx + 1 }} · {{ $report->drone?->drone_code }} · {{ $observedWib }}
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
        @endif

        {{-- Footer Signature --}}
        <footer class="pt-6 border-t border-slate-200 flex flex-wrap items-end justify-between gap-6 text-xs text-slate-600">
            <div>
                <div>Dokumen dihasilkan melalui sistem <strong>MonitorBos Command Center</strong>.</div>
                <div class="font-mono text-[11px] text-slate-400 mt-0.5">ID: {{ $report->report_number }} · Dicetak {{ now()->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</div>
            </div>
            <div class="text-center min-w-[180px]">
                <div class="text-slate-500">Operator Pemantau,</div>
                <div class="h-12"></div>
                <div class="font-bold text-slate-900 border-t border-slate-400 pt-1">{{ $report->user?->name ?? 'Operator Command Center' }}</div>
            </div>
        </footer>
    </article>

    <textarea id="waPayload" class="sr-only" aria-hidden="true">{{ $waText }}</textarea>
    <script>
        function copyWaReport() {
            const text = document.getElementById('waPayload').value;
            const btn = document.getElementById('waBtn');
            const done = () => {
                btn.textContent = 'Tersalin! Siap Paste ke WA';
                setTimeout(() => { btn.textContent = 'Salin Format WhatsApp'; }, 2600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(() => fallbackCopy(text, done));
            } else {
                fallbackCopy(text, done);
            }
        }
        function fallbackCopy(text, cb) {
            const el = document.createElement('textarea');
            el.value = text;
            document.body.appendChild(el);
            el.select();
            document.execCommand('copy');
            document.body.removeChild(el);
            cb();
        }
    </script>
</body>
</html>
