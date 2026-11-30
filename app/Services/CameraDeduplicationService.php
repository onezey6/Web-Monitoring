<?php

namespace App\Services;

use App\Models\Camera;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CameraDeduplicationService
{
    private const NOISE_WORDS = [
        'cctv', 'kamera', 'camera', 'cam', 'jl', 'jalan', 'simpang',
        'persimpangan', 'perempatan', 'pertigaan', 'lalin', 'lalulintas',
        'dki', 'jakarta', 'kota', 'kabupaten', 'kab', 'wilayah', 'area',
        'titik', 'pantau', 'monitoring', 'live', 'stream', 'publik',
    ];

    private const EPHEMERAL_QUERY_PARAMS = [
        'token', 't', 'ts', 'timestamp', 'expires', 'expire', 'exp',
        'sig', 'signature', 'auth', 'key', 'sid', 'session', '_', 'v',
    ];

    public function __construct(
        private readonly CameraCodeService $cameraCodeService
    ) {}

    /**
     * Sanitize universal stream input, extract iframe src if raw HTML is pasted,
     * block dangerous XSS schemes, and auto-detect stream_type.
     *
     * @return array{stream_url: string, stream_type: string}
     */
    public function parseUniversalStreamInput(string $rawInput, ?string $preferredType = null): array
    {
        $trimmed = trim($rawInput);

        if (preg_match('/<iframe\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $trimmed, $matches)) {
            $trimmed = trim(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif (preg_match('/<iframe\b[^>]*\bsrc\s*=\s*([^\s>]+)/is', $trimmed, $matches)) {
            $trimmed = trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $lower = strtolower($trimmed);
        if (
            $trimmed === '' ||
            preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html)\s*:/i', $lower)
        ) {
            throw new InvalidArgumentException('URL stream tidak valid atau mengandung skrip berbahaya.');
        }

        $detectedType = $preferredType && $preferredType !== 'Auto'
            ? $preferredType
            : $this->detectStreamType($trimmed);

        return [
            'stream_url' => $trimmed,
            'stream_type' => $detectedType,
        ];
    }

    public function detectStreamType(string $url): string
    {
        $lower = strtolower($url);

        if (str_starts_with($lower, 'rtsp://') || str_starts_with($lower, 'rtsps://')) {
            return 'RTSP_BRIDGE';
        }
        if (str_contains($lower, '.m3u8')) {
            return 'HLS';
        }
        if (preg_match('/\.(mjpg|mjpeg|jpg|jpeg|png)(\?|$)/i', $lower) || str_contains($lower, 'snapshot') || str_contains($lower, 'mjpeg')) {
            return 'MJPEG';
        }
        if (preg_match('/\.(mp4|webm|ogg)(\?|$)/i', $lower)) {
            return 'MP4';
        }
        if (str_contains($lower, 'webrtc') || str_contains($lower, 'whep') || str_contains($lower, ':1984/stream.html')) {
            return 'WebRTC';
        }

        return 'Embed';
    }

    /**
     * Layer 1: Normalize stream URL by removing ephemeral tokens, unifying http/https, and trimming trailing slash.
     */
    public function normalizeStreamUrl(string $url): string
    {
        $parsed = parse_url(trim($url));
        if (! is_array($parsed) || empty($parsed['host'])) {
            return rtrim(strtolower(trim($url)), '/');
        }

        $scheme = strtolower($parsed['scheme'] ?? 'http');
        if ($scheme === 'https') {
            $scheme = 'http';
        }

        $host = strtolower($parsed['host']);
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path = isset($parsed['path']) ? rtrim($parsed['path'], '/') : '';

        $queryString = '';
        if (! empty($parsed['query'])) {
            parse_str($parsed['query'], $params);
            foreach (self::EPHEMERAL_QUERY_PARAMS as $ephemeral) {
                unset($params[$ephemeral]);
            }
            if (! empty($params)) {
                ksort($params);
                $queryString = '?' . http_build_query($params);
            }
        }

        return "{$scheme}://{$host}{$port}{$path}{$queryString}";
    }

    /**
     * Normalize region & country labels so filters stay clean and consistent.
     */
    public function normalizeRegion(?string $region): ?string
    {
        if ($region === null || trim($region) === '') {
            return null;
        }

        $raw = trim($region);
        $key = strtolower(str_replace(['_', '-'], ' ', preg_replace('/\s+/', ' ', $raw) ?? $raw));

        $map = [
            'jakarta' => 'DKI Jakarta',
            'dki jakarta' => 'DKI Jakarta',
            'sekitar monas' => 'Sekitar Monas',
            'bali' => 'Bali',
            'batam' => 'Batam',
            'depok' => 'Kota Depok',
            'kota depok' => 'Kota Depok',
            'bandung' => 'Kota Bandung',
            'kota bandung' => 'Kota Bandung',
            'bogor' => 'Kota Bogor',
            'kota bogor' => 'Kota Bogor',
            'kabbogor' => 'Kabupaten Bogor',
            'kabbandung' => 'Kabupaten Bandung',
            'kabupaten bandung barat' => 'Kabupaten Bandung Barat',
            'malang' => 'Kota Malang',
            'kota malang' => 'Kota Malang',
            'kediri' => 'Kota Kediri',
            'kota kediri' => 'Kota Kediri',
            'garut' => 'Kabupaten Garut',
            'kabupaten garut' => 'Kabupaten Garut',
            'bekasi' => 'Kabupaten Bekasi',
            'kabupaten bekasi' => 'Kabupaten Bekasi',
            'pemalang' => 'Kabupaten Pemalang',
            'kabupaten pemalang' => 'Kabupaten Pemalang',
            'kota metro' => 'Kota Metro',
            'magelangkab' => 'Kabupaten Magelang',
            'jawatimur' => 'Jawa Timur',
            'ntb' => 'NTB',
            'ntt' => 'NTT',
            'babel' => 'Bangka Belitung',
            'kepri' => 'Kepulauan Riau',
            'kalbar' => 'Kalimantan Barat',
            'kalsel' => 'Kalimantan Selatan',
            'kalteng' => 'Kalimantan Tengah',
            'kaltim' => 'Kalimantan Timur',
            'kaltara' => 'Kalimantan Utara',
            'london (inggris)' => 'Inggris (London)',
            'inggris (london)' => 'Inggris (London)',
            'kuala lumpur' => 'Malaysia (Kuala Lumpur)',
            'malaysia (kuala lumpur)' => 'Malaysia (Kuala Lumpur)',
            'singapura' => 'Singapura',
            'finlandia' => 'Finlandia',
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        if ($raw === strtolower($raw) || str_contains($raw, '-')) {
            return ucwords($key);
        }

        return $raw;
    }

    /**
     * Layer 2: Clean camera name into normalized_name for fuzzy matching.
     */
    public function normalizeName(string $name): string
    {
        $clean = mb_strtolower($name, 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $clean) ?? $clean;

        $tokens = preg_split('/\s+/u', trim($clean)) ?: [];
        $filtered = array_values(array_filter(
            $tokens,
            fn (string $word): bool => $word !== '' && ! in_array($word, self::NOISE_WORDS, true)
        ));

        if ($filtered === []) {
            return trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);
        }

        return implode(' ', $filtered);
    }

    /**
     * Layer 3: Haversine distance in meters between two GPS coordinates.
     */
    public function haversineDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Upsert camera with 3-layer deduplication.
     * Returns ['action' => 'created'|'merged', 'camera' => Camera, 'reason' => ?string].
     */
    public function storeOrMerge(array $payload): array
    {
        $parsedStream = $this->parseUniversalStreamInput(
            (string) $payload['stream_url'],
            $payload['stream_type'] ?? null
        );

        $streamUrl = $parsedStream['stream_url'];
        $streamType = $parsedStream['stream_type'];
        $normalizedUrl = $this->normalizeStreamUrl($streamUrl);
        $normalizedName = $this->normalizeName((string) $payload['name']);
        $region = $this->normalizeRegion(
            isset($payload['region']) ? (string) $payload['region'] : null
        );
        $lat = isset($payload['latitude']) && is_numeric($payload['latitude']) ? (float) $payload['latitude'] : null;
        $lng = isset($payload['longitude']) && is_numeric($payload['longitude']) ? (float) $payload['longitude'] : null;

        $duplicateResult = $this->findDuplicate($normalizedUrl, $normalizedName, $region, $lat, $lng);

        if ($duplicateResult !== null) {
            /** @var Camera $existing */
            $existing = $duplicateResult['camera'];
            $reason = $duplicateResult['reason'];

            $this->mergeBackupUrl(
                $existing,
                $streamUrl,
                $streamType,
                (string) ($payload['source_portal'] ?? 'Unknown'),
                $normalizedUrl
            );

            return [
                'action' => 'merged',
                'camera' => $existing->fresh(),
                'reason' => $reason,
            ];
        }

        $camera = DB::transaction(function () use ($payload, $streamUrl, $streamType, $normalizedUrl, $normalizedName, $region, $lat, $lng): Camera {
            $fingerprint = $this->buildFingerprint($normalizedUrl, $normalizedName, $region);

            // Guard against exact fingerprint collision inside concurrent syncs
            $byFingerprint = Camera::query()->where('fingerprint', $fingerprint)->first();
            if ($byFingerprint !== null) {
                return $byFingerprint;
            }

            return $this->createStandaloneCamera([
                'fingerprint' => $fingerprint,
                'name' => (string) $payload['name'],
                'normalized_name' => $normalizedName,
                'category' => $payload['category'] ?? 'Publik',
                'region' => $region,
                'source_portal' => (string) ($payload['source_portal'] ?? 'Manual'),
                'stream_type' => $streamType,
                'stream_url' => $streamUrl,
                'use_proxy' => (bool) ($payload['use_proxy'] ?? false),
                'latitude' => $lat,
                'longitude' => $lng,
                'location' => (string) ($payload['location'] ?? ($region ?: 'Indonesia')),
                'status' => $payload['status'] ?? 'Online',
            ]);
        });

        return [
            'action' => 'created',
            'camera' => $camera,
            'reason' => null,
        ];
    }

    /**
     * @return array{camera: Camera, reason: string}|null
     */
    private function findDuplicate(
        string $normalizedUrl,
        string $normalizedName,
        ?string $region,
        ?float $lat,
        ?float $lng
    ): ?array {
        $mergeDistinctUrls = (bool) config('cctv.deduplication.merge_distinct_urls', false);
        $similarityThreshold = (float) config('cctv.deduplication.similarity_threshold', 85.0);
        $gpsRadiusMeters = (float) config('cctv.deduplication.gps_radius_meters', 50.0);

        // Layer 1: Normalized URL & Canonical Cross-Format Channel Key
        $canonicalKey = $this->extractCanonicalChannelKey($normalizedUrl);
        $host = parse_url($normalizedUrl, PHP_URL_HOST) ?: '';
        $isJogja = str_starts_with($canonicalKey, 'jogja-stream://');

        $urlCandidates = ($host !== '' || $isJogja)
            ? Camera::query()
                ->select(['id', 'camera_code', 'name', 'normalized_name', 'region', 'stream_url', 'backup_urls', 'latitude', 'longitude'])
                ->where(function ($q) use ($host, $isJogja): void {
                    if ($isJogja) {
                        $q->where('stream_url', 'like', '%jogjaprov.go.id%')
                            ->orWhere('stream_url', 'like', '%jogjakota.go.id%');
                    } else {
                        $q->where('stream_url', 'like', "%{$host}%")
                            ->orWhere('backup_urls', 'like', "%{$host}%");
                    }
                })
                ->get()
            : collect();

        foreach ($urlCandidates as $candidate) {
            if (
                $this->normalizeStreamUrl($candidate->stream_url) === $normalizedUrl
                || $this->extractCanonicalChannelKey($candidate->stream_url) === $canonicalKey
            ) {
                return ['camera' => $candidate, 'reason' => 'Channel Stream Identik (Layer 1)'];
            }
            foreach ($candidate->backup_urls ?? [] as $backup) {
                if (is_array($backup) && ! empty($backup['stream_url'])) {
                    $bUrl = (string) $backup['stream_url'];
                    if (
                        $this->normalizeStreamUrl($bUrl) === $normalizedUrl
                        || $this->extractCanonicalChannelKey($bUrl) === $canonicalKey
                    ) {
                        return ['camera' => $candidate, 'reason' => 'Channel Backup Identik (Layer 1)'];
                    }
                }
            }
        }

        // Only merge distinct stream URLs by name/GPS when explicitly enabled
        if (! $mergeDistinctUrls) {
            return null;
        }

        // Fast-path exact normalized_name check via indexed columns
        if ($normalizedName !== '') {
            $exactNameQuery = Camera::query()
                ->select(['id', 'camera_code', 'name', 'normalized_name', 'region', 'stream_url', 'backup_urls', 'latitude', 'longitude'])
                ->where('normalized_name', $normalizedName);
            if ($region !== null) {
                $exactNameQuery->where(function ($q) use ($region): void {
                    $q->where('region', $region)->orWhereNull('region');
                });
            }
            if ($exactMatch = $exactNameQuery->first()) {
                return ['camera' => $exactMatch, 'reason' => 'Nama Bersih Sama Persis (Layer 2)'];
            }
        }

        // Layer 2: Fuzzy Name Match (>= 85%) scoped to same region
        if ($normalizedName !== '') {
            $regionCandidates = Camera::query()
                ->select(['id', 'camera_code', 'name', 'normalized_name', 'region', 'stream_url', 'backup_urls', 'latitude', 'longitude'])
                ->when($region !== null, fn ($q) => $q->where(fn ($sub) => $sub->where('region', $region)->orWhereNull('region')))
                ->get();

            foreach ($regionCandidates as $candidate) {
                if ($candidate->normalized_name === '') {
                    continue;
                }
                $percent = 0.0;
                similar_text($normalizedName, $candidate->normalized_name, $percent);
                if ($percent >= $similarityThreshold) {
                    return [
                        'camera' => $candidate,
                        'reason' => sprintf('Kemiripan Nama %.1f%% di %s (Layer 2)', $percent, $region ?? 'Umum'),
                    ];
                }
            }
        }

        // Layer 3: GPS Proximity (< 50 meters) using bounding-box prefilter
        if ($lat !== null && $lng !== null) {
            $delta = 0.001; // ~111m bounding box
            $gpsCandidates = Camera::query()
                ->select(['id', 'camera_code', 'name', 'normalized_name', 'region', 'stream_url', 'backup_urls', 'latitude', 'longitude'])
                ->whereBetween('latitude', [$lat - $delta, $lat + $delta])
                ->whereBetween('longitude', [$lng - $delta, $lng + $delta])
                ->get();

            foreach ($gpsCandidates as $candidate) {
                $distance = $this->haversineDistanceMeters(
                    $lat,
                    $lng,
                    (float) $candidate->latitude,
                    (float) $candidate->longitude
                );
                if ($distance < $gpsRadiusMeters) {
                    return [
                        'camera' => $candidate,
                        'reason' => sprintf('Jarak GPS %.1fm < %.0fm (Layer 3)', $distance, $gpsRadiusMeters),
                    ];
                }
            }
        }

        return null;
    }

    private function mergeBackupUrl(
        Camera $existing,
        string $streamUrl,
        string $streamType,
        string $sourcePortal,
        string $normalizedNewUrl
    ): void {
        if ($this->normalizeStreamUrl($existing->stream_url) === $normalizedNewUrl) {
            return;
        }

        $backups = $existing->backup_urls ?? [];
        foreach ($backups as $backup) {
            if (is_array($backup) && ! empty($backup['stream_url'])) {
                if ($this->normalizeStreamUrl((string) $backup['stream_url']) === $normalizedNewUrl) {
                    return;
                }
            }
        }

        $backups[] = [
            'source_portal' => $sourcePortal,
            'stream_type' => $streamType,
            'stream_url' => $streamUrl,
            'added_at' => now()->toIso8601String(),
        ];

        $existing->update(['backup_urls' => $backups]);
    }

    /**
     * Split all distinct backup_urls entries into standalone Camera records so each stream
     * appears directly as its own dashboard card without manual switching.
     *
     * @return array{parents_processed: int, created: int, skipped_duplicates: int}
     */
    public function splitAllBackups(): array
    {
        $seenKeys = [];
        foreach (Camera::query()->pluck('stream_url') as $url) {
            $seenKeys[$this->extractCanonicalChannelKey((string) $url)] = true;
        }

        $parentsProcessed = 0;
        $created = 0;
        $skippedDuplicates = 0;

        $parents = Camera::query()
            ->whereNotNull('backup_urls')
            ->get()
            ->filter(fn (Camera $c): bool => is_array($c->backup_urls) && count($c->backup_urls) > 0);

        DB::transaction(function () use ($parents, &$seenKeys, &$parentsProcessed, &$created, &$skippedDuplicates): void {
            foreach ($parents as $parent) {
                $parentsProcessed++;
                $index = 1;

                foreach ($parent->backup_urls ?? [] as $backup) {
                    if (! is_array($backup) || empty($backup['stream_url'])) {
                        continue;
                    }

                    try {
                        $parsed = $this->parseUniversalStreamInput(
                            (string) $backup['stream_url'],
                            $backup['stream_type'] ?? null
                        );
                    } catch (InvalidArgumentException) {
                        $skippedDuplicates++;
                        continue;
                    }

                    $normUrl = $this->normalizeStreamUrl($parsed['stream_url']);
                    $canonicalKey = $this->extractCanonicalChannelKey($parsed['stream_url']);
                    if (isset($seenKeys[$canonicalKey])) {
                        $skippedDuplicates++;
                        continue;
                    }
                    $seenKeys[$canonicalKey] = true;

                    $portal = (string) ($backup['source_portal'] ?? $parent->source_portal);
                    $name = $this->deriveBackupCameraName($parent->name, $parsed['stream_url'], $portal, $index);
                    $normName = $this->normalizeName($name);
                    $fingerprint = $this->buildFingerprint($normUrl, $normName, $parent->region);

                    if (Camera::query()->where('fingerprint', $fingerprint)->exists()) {
                        $fingerprint = hash('sha256', $fingerprint . '|' . $index . '|' . microtime(true));
                    }

                    $this->createStandaloneCamera([
                        'fingerprint' => $fingerprint,
                        'name' => $name,
                        'normalized_name' => $normName,
                        'category' => $parent->category,
                        'region' => $parent->region,
                        'source_portal' => $portal,
                        'stream_type' => $parsed['stream_type'],
                        'stream_url' => $parsed['stream_url'],
                        'use_proxy' => (bool) $parent->use_proxy,
                        'latitude' => $parent->latitude,
                        'longitude' => $parent->longitude,
                        'location' => $parent->location,
                        'status' => $parent->status,
                    ]);

                    $created++;
                    $index++;
                }

                $parent->update(['backup_urls' => []]);
            }
        });

        return [
            'parents_processed' => $parentsProcessed,
            'created' => $created,
            'skipped_duplicates' => $skippedDuplicates,
        ];
    }

    private function buildFingerprint(string $normalizedUrl, string $normalizedName, ?string $region): string
    {
        return hash('sha256', $normalizedUrl . '|' . $normalizedName . '|' . strtolower((string) $region));
    }

    private function createStandaloneCamera(array $attributes): Camera
    {
        return Camera::create([
            'camera_code' => $this->cameraCodeService->generateNextCode(),
            'fingerprint' => $attributes['fingerprint'],
            'name' => mb_substr(trim((string) $attributes['name']), 0, 150),
            'normalized_name' => mb_substr((string) $attributes['normalized_name'], 0, 180),
            'category' => ($attributes['category'] ?? 'Publik') === 'Kantor' ? 'Kantor' : 'Publik',
            'region' => ! empty($attributes['region']) ? mb_substr((string) $attributes['region'], 0, 100) : null,
            'source_portal' => mb_substr((string) ($attributes['source_portal'] ?? 'Manual'), 0, 100),
            'stream_type' => mb_substr((string) ($attributes['stream_type'] ?? 'Embed'), 0, 40),
            'stream_url' => (string) $attributes['stream_url'],
            'backup_urls' => [],
            'use_proxy' => (bool) ($attributes['use_proxy'] ?? false),
            'latitude' => $attributes['latitude'] ?? null,
            'longitude' => $attributes['longitude'] ?? null,
            'location' => mb_substr(trim((string) ($attributes['location'] ?? 'Indonesia')), 0, 200),
            'status' => ($attributes['status'] ?? 'Online') === 'Offline' ? 'Offline' : 'Online',
            'last_checked_at' => now(),
        ]);
    }

    /**
     * Extract canonical physical camera channel key so cross-format mirrors
     * (/embed.html vs /index.m3u8, go2rtc ?src=, baliprov ?id=, jogja .stream mirrors)
     * resolve to one shared key without collapsing distinct camera angles/rooms.
     */
    public function extractCanonicalChannelKey(string $url): string
    {
        $normalized = $this->normalizeStreamUrl($url);
        $parsed = parse_url($normalized);
        if (! is_array($parsed) || empty($parsed['host'])) {
            return strtolower(trim($url));
        }

        $host = preg_replace('/^www\./', '', strtolower($parsed['host'])) ?? strtolower($parsed['host']);
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path = strtolower(trim($parsed['path'] ?? '', '/'));

        $params = [];
        if (! empty($parsed['query'])) {
            parse_str($parsed['query'], $params);
            foreach (['autoplay', 'mute', 'playsinline', 'rel', 'embed', 'proto'] as $playerParam) {
                unset($params[$playerParam]);
            }
            ksort($params);
        }

        if (
            (str_ends_with($host, 'jogjaprov.go.id') || str_ends_with($host, 'jogjakota.go.id'))
            && preg_match('#/([^/]+)\.stream(?:/|$)#i', '/' . $path, $match)
        ) {
            $slug = strtolower($match[1]);
            $slug = preg_replace('/^(atcs_|lampu_merah_|atcs-|lampu-merah-)/i', '', $slug) ?? $slug;
            $slug = str_replace(['_view_', '-view-', 'view_'], '_', $slug);
            $slug = preg_replace('/[^a-z0-9]/', '', $slug) ?? $slug;
            if (strlen($slug) >= 5) {
                return 'jogja-stream://' . $slug;
            }
        }

        if ($host === 'transcode.baliprov.go.id') {
            if (! empty($params['id'])) {
                return 'baliprov://' . strtolower(trim((string) $params['id']));
            }
            if (preg_match('#^cctv/([^/]+)(?:/|$)#i', $path, $match)) {
                return 'baliprov://' . strtolower($match[1]);
            }
        }

        if ($host === 'cctv.dpuprkotang.info' && ! empty($params['src'])) {
            return 'dpuprkotang://' . strtolower(trim((string) $params['src']));
        }

        if (str_contains($path, '/')) {
            $path = preg_replace(
                '#/(index\.m3u8|playlist\.m3u8|master\.m3u8|chunklist\.m3u8|embed\.html|player\.html)$#i',
                '',
                $path
            ) ?? $path;
        }

        $qs = $params !== [] ? '?' . http_build_query($params) : '';

        return "{$host}{$port}/{$path}{$qs}";
    }

    /**
     * Deduplicate cross-format/cross-portal mirror cameras, keep the highest quality stream (HLS > MP4 > Embed),
     * transfer the cleanest name/GPS/pins/incidents to the surviving card, and fix generic Index/Playlist names.
     *
     * @return array{mirror_groups: int, removed: int, renamed: int}
     */
    public function deduplicateCanonicalMirrorsAndFixNames(): array
    {
        $typeRank = [
            'HLS' => 50,
            'RTSP_BRIDGE' => 45,
            'MP4' => 40,
            'MJPEG' => 30,
            'WebRTC' => 20,
            'Embed' => 10,
            'Custom' => 5,
        ];

        $cameras = Camera::query()->orderBy('id')->get();
        $groups = [];
        foreach ($cameras as $cam) {
            $groups[$this->extractCanonicalChannelKey($cam->stream_url)][] = $cam;
        }

        $mirrorGroups = 0;
        $removed = 0;
        $renamed = 0;

        DB::transaction(function () use ($groups, $typeRank, &$mirrorGroups, &$removed, &$renamed): void {
            foreach ($groups as $group) {
                if (count($group) <= 1) {
                    continue;
                }

                $mirrorGroups++;
                usort($group, function (Camera $a, Camera $b) use ($typeRank): int {
                    $scoreA = ($typeRank[$a->stream_type] ?? 0)
                        + ($a->latitude !== null && $a->longitude !== null ? 5 : 0)
                        + ($a->is_pinned ? 3 : 0)
                        + (! $this->isGenericOrTokenName($a->name) ? 2 : 0);
                    $scoreB = ($typeRank[$b->stream_type] ?? 0)
                        + ($b->latitude !== null && $b->longitude !== null ? 5 : 0)
                        + ($b->is_pinned ? 3 : 0)
                        + (! $this->isGenericOrTokenName($b->name) ? 2 : 0);

                    return $scoreB <=> $scoreA ?: ($a->id <=> $b->id);
                });

                /** @var Camera $winner */
                $winner = $group[0];
                $losers = array_slice($group, 1);

                $bestName = $this->pickBestCameraName($group);
                $lat = $winner->latitude;
                $lng = $winner->longitude;
                $pinned = (bool) $winner->is_pinned;
                $bestLocation = $winner->location;

                foreach ($losers as $loser) {
                    if ($lat === null && $loser->latitude !== null && $loser->longitude !== null) {
                        $lat = $loser->latitude;
                        $lng = $loser->longitude;
                    }
                    if ($loser->is_pinned) {
                        $pinned = true;
                    }
                    if (
                        (empty($bestLocation) || strtolower($bestLocation) === 'indonesia')
                        && ! empty($loser->location)
                    ) {
                        $bestLocation = $loser->location;
                    }

                    DB::table('camera_incidents')
                        ->where('camera_id', $loser->id)
                        ->update(['camera_id' => $winner->id]);

                    $loser->delete();
                    $removed++;
                }

                $updates = [];
                if ($bestName !== $winner->name) {
                    $updates['name'] = $bestName;
                    $updates['normalized_name'] = mb_substr($this->normalizeName($bestName), 0, 180);
                    $renamed++;
                }
                if ($lat !== $winner->latitude || $lng !== $winner->longitude) {
                    $updates['latitude'] = $lat;
                    $updates['longitude'] = $lng;
                }
                if ($pinned !== (bool) $winner->is_pinned) {
                    $updates['is_pinned'] = $pinned;
                }
                if ($bestLocation !== $winner->location) {
                    $updates['location'] = $bestLocation;
                }

                if ($updates !== []) {
                    $winner->update($updates);
                }
            }

            // Second pass: clean up any remaining generic/token names (Index, Playlist, ULIDs)
            Camera::query()->orderBy('id')->chunkById(500, function ($chunk) use (&$renamed): void {
                foreach ($chunk as $cam) {
                    if (! $this->isGenericOrTokenName($cam->name)) {
                        continue;
                    }

                    $fallback = ($cam->location && strtolower($cam->location) !== 'indonesia')
                        ? $cam->location
                        : ($cam->region ?: 'Kamera CCTV');
                    $fixedName = $this->deriveBackupCameraName($fallback, $cam->stream_url, $cam->source_portal, 1);
                    if ($this->isGenericOrTokenName($fixedName) || str_contains($fixedName, "({$cam->source_portal} #1)")) {
                        $fixedName = mb_substr($fallback, 0, 150);
                    }

                    if ($fixedName !== '' && $fixedName !== $cam->name) {
                        $cam->update([
                            'name' => $fixedName,
                            'normalized_name' => mb_substr($this->normalizeName($fixedName), 0, 180),
                        ]);
                        $renamed++;
                    }
                }
            });
        });

        return [
            'mirror_groups' => $mirrorGroups,
            'removed' => $removed,
            'renamed' => $renamed,
        ];
    }

    private function isGenericOrTokenName(string $name): bool
    {
        $clean = strtolower(trim($name));
        if ($clean === '') {
            return true;
        }
        $generic = [
            'index', 'playlist', 'chunklist', 'master', 'live', 'hls', 'cctv',
            'embed', 'public', 'stream', 'streams', 'player', 'cctv player',
            'stream player', 'video player', 'play', 'view', 'video',
        ];
        if (in_array($clean, $generic, true)) {
            return true;
        }

        // Opaque ULID / hex / numeric stream tokens without spaces (e.g. 01jsr4h8jwz9f0akrk9bd48qt7)
        return ! str_contains($clean, ' ') && preg_match('/^[0-9a-z_-]{16,}$/i', $clean) === 1 && preg_match('/\d/', $clean) === 1;
    }

    /**
     * @param array<int, Camera> $group
     */
    private function pickBestCameraName(array $group): string
    {
        $candidates = array_values(array_filter(
            $group,
            fn (Camera $c): bool => ! $this->isGenericOrTokenName($c->name)
        ));
        if ($candidates === []) {
            return $group[0]->name;
        }

        usort($candidates, function (Camera $a, Camera $b): int {
            $scoreA = (str_contains($a->name, ' ') ? 10 : 0) + min(strlen($a->name), 60);
            $scoreB = (str_contains($b->name, ' ') ? 10 : 0) + min(strlen($b->name), 60);

            return $scoreB <=> $scoreA;
        });

        return $candidates[0]->name;
    }

    private function deriveBackupCameraName(string $parentName, string $streamUrl, string $portal, int $index): string
    {
        $path = (string) (parse_url($streamUrl, PHP_URL_PATH) ?? '');
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $ignored = [
            'playlist', 'index', 'chunklist', 'master', 'live', 'hls', 'cctv',
            'embed', 'public', 'stream', 'streams', 'player', 'cctv-player',
            'cctv_player', 'play', 'view', 'video', 'api', 'cctv-proxy',
        ];

        foreach (array_reverse($segments) as $seg) {
            $clean = preg_replace('/\.(stream|m3u8|mp4|webm|jpg|jpeg|mjpg|mjpeg|html|php)$/i', '', $seg) ?? $seg;
            $lowerClean = strtolower($clean);
            if ($clean === '' || is_numeric($clean) || in_array($lowerClean, $ignored, true)) {
                continue;
            }
            $isOpaqueToken = ! str_contains($clean, ' ') && preg_match('/^[0-9a-z]{16,}$/i', $clean) === 1 && preg_match('/\d/', $clean) === 1;
            if ($isOpaqueToken) {
                continue;
            }
            $readable = trim((string) preg_replace('/[_\-.]+/', ' ', $clean));
            $isHexOnly = preg_match('/^[0-9a-f\s]+$/i', $readable) === 1;
            if (! $isHexOnly && preg_match('/[a-zA-Z]{4,}/', $readable) && preg_match('/[aeiou]/i', $readable) && strlen($readable) >= 5 && strlen($readable) <= 80) {
                return mb_substr(ucwords($readable), 0, 150);
            }
        }

        return mb_substr("{$parentName} ({$portal} #{$index})", 0, 150);
    }
}
