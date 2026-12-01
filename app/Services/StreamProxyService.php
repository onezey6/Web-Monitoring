<?php

namespace App\Services;

use App\Models\Camera;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StreamProxyService
{
    /**
     * Validate that target URL belongs to the camera's allowlisted origins (SSRF protection)
     * and proxy the HLS playlist / TS segment / MJPEG stream with clean CORS headers.
     */
    public function proxy(Camera $camera, ?string $requestedUrl = null): Response|StreamedResponse
    {
        $targetUrl = $requestedUrl ? trim($requestedUrl) : $camera->resolved_stream_url;

        if (! $this->isAllowedForCamera($camera, $targetUrl)) {
            throw new RuntimeException('URL target ditolak oleh kebijakan anti-SSRF proxy.');
        }

        $playlistCacheKey = 'cctv:m3u8:'.$camera->id.':'.md5($targetUrl);
        if (($requestedUrl === null || str_contains(strtolower($targetUrl), '.m3u8')) && Cache::has($playlistCacheKey)) {
            $cachedM3u8 = (string) Cache::get($playlistCacheKey);

            return response($cachedM3u8, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            ]);
        }

        $timeout = min(max((int) config('cctv.proxy.timeout', 10), 6), 12);

        $upstream = Http::connectTimeout(3)
            ->timeout($timeout)
            ->withHeaders(self::upstreamHeadersFor($targetUrl))
            ->withOptions(['stream' => true, 'verify' => false])
            ->get($targetUrl);

        if (! $upstream->successful()) {
            return response('Upstream stream unavailable (HTTP '.$upstream->status().')', 502)
                ->header('Access-Control-Allow-Origin', '*');
        }

        $contentType = $upstream->header('Content-Type') ?: 'application/octet-stream';
        $isPlaylist = str_contains(strtolower($targetUrl), '.m3u8')
            || str_contains(strtolower($contentType), 'mpegurl');

        if ($isPlaylist) {
            $body = $upstream->body();
            $rewritten = $this->rewriteM3u8Playlist($body, $targetUrl, $camera);
            Cache::put($playlistCacheKey, $rewritten, 2);

            return response($rewritten, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            ]);
        }

        $psrBody = $upstream->toPsrResponse()->getBody();
        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-cache',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
        ];
        $contentLength = $upstream->header('Content-Length');
        if ($contentLength !== '' && ! str_contains(strtolower($contentType), 'multipart/x-mixed-replace')) {
            $headers['Content-Length'] = $contentLength;
        }

        return response()->stream(function () use ($psrBody): void {
            while (! $psrBody->eof()) {
                echo $psrBody->read(16384);
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, 200, $headers);
    }

    /**
     * Build upstream request headers, adding required Referer/Origin for anti-scraper portals.
     *
     * @return array<string, string>
     */
    public static function upstreamHeadersFor(string $url): array
    {
        $headers = [
            'User-Agent' => (string) config('cctv.sync.user_agent'),
        ];

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (str_contains($host, 'cctvnusantara.com') || str_contains($host, '99apps.id')) {
            $headers['Referer'] = 'https://cctvnusantara.com/';
            $headers['Origin'] = 'https://cctvnusantara.com';
            $headers['User-Agent'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
        } elseif (str_contains($host, 'balitower.co.id')) {
            $headers['Referer'] = (string) (preg_replace('#/[^/]+$#', '/embed.html', $url) ?: $url);
            $headers['User-Agent'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
        }

        return $headers;
    }

    /**
     * Prevent SSRF: only allow exact allowlisted URLs or sub-paths on the exact same host/port
     * as one of the camera's registered stream URLs.
     */
    public function isAllowedForCamera(Camera $camera, string $targetUrl): bool
    {
        $parsedTarget = parse_url($targetUrl);
        if (! is_array($parsedTarget) || empty($parsedTarget['scheme']) || empty($parsedTarget['host'])) {
            return false;
        }

        $scheme = strtolower($parsedTarget['scheme']);
        if (! in_array($scheme, config('cctv.proxy.allowed_schemes', ['http', 'https']), true)) {
            return false;
        }

        $targetHost = strtolower($parsedTarget['host']);
        $targetPort = $parsedTarget['port'] ?? ($scheme === 'https' ? 443 : 80);

        foreach ($camera->getAllAllowedStreamUrls() as $allowedUrl) {
            $parsedAllowed = parse_url($allowedUrl);
            if (! is_array($parsedAllowed) || empty($parsedAllowed['host'])) {
                continue;
            }
            $allowedScheme = strtolower($parsedAllowed['scheme'] ?? 'http');
            $allowedHost = strtolower($parsedAllowed['host']);
            $allowedPort = $parsedAllowed['port'] ?? ($allowedScheme === 'https' ? 443 : 80);

            if ($targetHost === $allowedHost && (int) $targetPort === (int) $allowedPort) {
                return true;
            }
        }

        return false;
    }

    private function rewriteM3u8Playlist(string $content, string $baseUrl, Camera $camera): string
    {
        $proxyBase = route('proxy.stream', ['camera' => $camera->id]);
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $rewritten = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                // Rewrite URI="..." inside EXT-X-KEY or EXT-X-MAP tags
                if (str_contains($trimmed, 'URI="')) {
                    $trimmed = preg_replace_callback('/URI="([^"]+)"/', function (array $m) use ($baseUrl, $proxyBase): string {
                        $abs = $this->resolveRelativeUrl($baseUrl, $m[1]);

                        return 'URI="'.$proxyBase.'?url='.urlencode($abs).'"';
                    }, $trimmed) ?? $trimmed;
                }
                $rewritten[] = $trimmed;

                continue;
            }

            $absoluteSegmentUrl = $this->resolveRelativeUrl($baseUrl, $trimmed);
            $rewritten[] = $proxyBase.'?url='.urlencode($absoluteSegmentUrl);
        }

        return implode("\n", $rewritten);
    }

    private function resolveRelativeUrl(string $baseUrl, string $relative): string
    {
        if (preg_match('/^https?:\/\//i', $relative)) {
            return $relative;
        }

        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';

        if (str_starts_with($relative, '/')) {
            return "{$scheme}://{$host}{$port}{$relative}";
        }

        $basePath = $parsed['path'] ?? '/';
        $dir = rtrim(dirname($basePath), '/\\');

        return "{$scheme}://{$host}{$port}{$dir}/{$relative}";
    }
}
