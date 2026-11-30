<?php

namespace App\Services\CctvAdapters;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MatanyaBatamAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'matanya.batam';
    }

    public function portalName(): string
    {
        return 'Matanya Batam';
    }

    public function fetchFeeds(): array
    {
        try {
            $homeResponse = $this->httpClient()->get('https://matanya.batam.go.id/');
            if (! $homeResponse->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal matanya.batam merespons HTTP {$homeResponse->status()}.",
                ];
            }

            $html = $homeResponse->body();
            preg_match_all(
                '/href\s*=\s*["\'](https?:\/\/matanya\.batam\.go\.id\/index\.php\/Streaming\/live\/\d+[^"\']*)["\']/i',
                $html,
                $matches
            );

            $detailUrls = array_values(array_unique($matches[1] ?? []));
            if ($detailUrls === []) {
                return $this->fetchFromEndpointsOrHtml(
                    ['https://matanya.batam.go.id/api/cctv'],
                    'https://matanya.batam.go.id/',
                    'Batam'
                );
            }

            $timeout = (int) config('cctv.sync.timeout', 6);
            $userAgent = (string) config('cctv.sync.user_agent');

            $responses = Http::pool(fn (Pool $pool) => collect($detailUrls)->map(
                fn (string $url, int $idx) => $pool->as((string) $idx)
                    ->connectTimeout(3)
                    ->timeout($timeout)
                    ->withHeaders(['User-Agent' => $userAgent])
                    ->withOptions(['verify' => false])
                    ->get($url)
            )->all());

            $items = [];
            $seenStreams = [];

            foreach ($responses as $idx => $res) {
                if ($res instanceof Throwable || ! $res->successful()) {
                    continue;
                }

                $body = $res->body();
                if (! preg_match('/https?:\/\/matanya\.batam\.go\.id\/cctv\/[^\s"\'<>]+\.m3u8/i', $body, $m3u8Match)) {
                    continue;
                }

                $streamUrl = $m3u8Match[0];
                if (isset($seenStreams[$streamUrl])) {
                    continue;
                }
                $seenStreams[$streamUrl] = true;

                $name = '';
                if (preg_match('/<(?:h[1-5]|title)[^>]*>\s*([^<]{3,120})\s*<\/(?:h[1-5]|title)>/is', $body, $titleMatch)) {
                    $candidate = trim(html_entity_decode(strip_tags($titleMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($candidate !== '' && ! str_contains(strtolower($candidate), 'matanya')) {
                        $name = $candidate;
                    }
                }

                if ($name === '' && preg_match('/\/cctv\/([^\/]+)\/stream\.m3u8/i', $streamUrl, $slugMatch)) {
                    $name = ucwords(str_replace(['_', '-'], ' ', $slugMatch[1]));
                }

                $items[] = [
                    'name' => $name ?: 'Matanya Batam #' . ((int) $idx + 1),
                    'region' => 'Batam',
                    'location' => $name ?: 'Batam',
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => 'HLS',
                    'latitude' => null,
                    'longitude' => null,
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:matanya.batam] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi matanya.batam: {$e->getMessage()}"];
        }
    }
}
