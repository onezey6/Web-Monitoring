<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class JakCctvAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'jakcctv';
    }

    public function portalName(): string
    {
        return 'JakCCTV Jakarta';
    }

    public function fetchFeeds(): array
    {
        $items = [];
        $seen = [];

        for ($page = 1; $page <= 10; $page++) {
            try {
                $response = $this->httpClient()->get('https://jakcctv.jakarta.go.id/publik/data', [
                    'q' => '',
                    'page' => $page,
                ]);

                if (! $response->successful()) {
                    if ($page === 1) {
                        return $this->fetchFromEndpointsOrHtml(
                            ['https://jakcctv.jakarta.go.id/api/cctv'],
                            'https://jakcctv.jakarta.go.id/publik',
                            'DKI Jakarta'
                        );
                    }
                    break;
                }

                $json = $response->json();
                $cardsHtml = is_array($json) ? ($json['cards'] ?? '') : '';
                if (! is_string($cardsHtml) || trim($cardsHtml) === '') {
                    break;
                }

                $extracted = $this->extractCardsFromHtml($cardsHtml, $seen);
                if ($extracted === []) {
                    break;
                }

                array_push($items, ...$extracted);
            } catch (Throwable $e) {
                Log::warning("[CCTV Sync:jakcctv] Page {$page} error: {$e->getMessage()}");
                if ($page === 1) {
                    return ['items' => [], 'error' => "Gagal menghubungi jakcctv: {$e->getMessage()}"];
                }
                break;
            }
        }

        if ($items === []) {
            return [
                'items' => [],
                'error' => 'Tidak ditemukan feed kamera dari jakcctv.jakarta.go.id/publik.',
            ];
        }

        return ['items' => $items, 'error' => null];
    }

    /**
     * Extract camera titles and iframe embed URLs from JakCCTV /publik/data HTML cards.
     *
     * @param  array<string, bool>  $seen
     * @return array<int, array<string, mixed>>
     */
    private function extractCardsFromHtml(string $html, array &$seen): array
    {
        $items = [];

        if (! preg_match_all('/<iframe\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $html, $iframeMatches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($iframeMatches[1] as $idx => $match) {
            $src = trim(html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $offset = $match[1];
            if ($src === '' || isset($seen[$src])) {
                continue;
            }
            $seen[$src] = true;

            // Look near the iframe for the card heading/title
            $chunkStart = max(0, $offset - 800);
            $chunkAfter = substr($html, $offset, 800);
            $chunkAround = substr($html, $chunkStart, 800) . $chunkAfter;

            $name = '';
            if (preg_match('/<(?:h[1-6]|div|p|span)[^>]*class=["\'][^"\']*(?:title|name|card-title|font-semibold|font-bold)[^"\']*["\'][^>]*>\s*([^<]{4,140})\s*</is', $chunkAround, $titleMatch)) {
                $name = trim(html_entity_decode(strip_tags($titleMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }

            if ($name === '' && preg_match('/\d+_([^\/]+)\/embed\.html/i', $src, $slugMatch)) {
                $name = trim(str_replace(['_', '-'], ' ', $slugMatch[1]));
            }

            if ($name === '') {
                $name = 'JakCCTV Kamera #' . (count($seen));
            }

            $location = preg_replace('/\s*\(CCTV-\d+\)\s*$/i', '', $name) ?: $name;

            $items[] = [
                'name' => $name,
                'region' => 'DKI Jakarta',
                'location' => $location,
                'source_portal' => $this->portalKey(),
                'category' => 'Publik',
                'stream_url' => $src,
                'stream_type' => 'Embed',
                'latitude' => null,
                'longitude' => null,
            ];
        }

        return $items;
    }
}
