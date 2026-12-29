<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalWorldWebcamsAdapter extends AbstractPortalAdapter
{
    /**
     * Verified official 24/7 public city & landmark live webcam channels (similar to OSINT globe embeds).
     *
     * @var array<int, array{name: string, region: string, location: string, lat: float, lng: float, handle_url: string, fallback_video_id: string}>
     */
    private const CHANNELS = [
        [
            'name' => 'Tokyo Shibuya / Shinjuku Live (ANN)',
            'region' => 'Jepang',
            'location' => 'Tokyo, Jepang',
            'lat' => 35.6595,
            'lng' => 139.7004,
            'handle_url' => 'https://www.youtube.com/@ANNnewsCH/live',
            'fallback_video_id' => 'SfuI-MyEN7Y',
        ],
        [
            'name' => 'Tokyo Shinjuku Street Live',
            'region' => 'Jepang',
            'location' => 'Shinjuku, Tokyo, Jepang',
            'lat' => 35.6938,
            'lng' => 139.7034,
            'handle_url' => 'https://www.youtube.com/@livetokyoshinjukulivech5482/live',
            'fallback_video_id' => 'gFRtAAmiFbE',
        ],
        [
            'name' => 'Sapporo Odori Park Live',
            'region' => 'Jepang',
            'location' => 'Sapporo, Hokkaido, Jepang',
            'lat' => 43.0600,
            'lng' => 141.3510,
            'handle_url' => 'https://www.youtube.com/watch?v=N7k3Q5rMZfM',
            'fallback_video_id' => 'N7k3Q5rMZfM',
        ],
        [
            'name' => 'Fukuoka Hakata Station Live',
            'region' => 'Jepang',
            'location' => 'Fukuoka, Kyushu, Jepang',
            'lat' => 33.5897,
            'lng' => 130.4207,
            'handle_url' => 'https://www.youtube.com/watch?v=xvN_GxkVjKs',
            'fallback_video_id' => 'xvN_GxkVjKs',
        ],
        [
            'name' => 'Seoul — Han River & City Live',
            'region' => 'Korea Selatan',
            'location' => 'Seoul, Korea Selatan',
            'lat' => 37.5117,
            'lng' => 126.9960,
            'handle_url' => 'https://www.youtube.com/@DailySeoul/live',
            'fallback_video_id' => 'RVvYQghFCXk',
        ],
        [
            'name' => 'Taipei — Elephant Mountain / Taipei 101 Live',
            'region' => 'Taiwan',
            'location' => 'Taipei, Taiwan',
            'lat' => 25.0339,
            'lng' => 121.5645,
            'handle_url' => 'https://www.youtube.com/@TaipeiTravelOfficial/live',
            'fallback_video_id' => '215ahZ_0rTg',
        ],
        [
            'name' => 'Sydney Harbour Live Cam',
            'region' => 'Australia',
            'location' => 'Sydney, New South Wales, Australia',
            'lat' => -33.8568,
            'lng' => 151.2153,
            'handle_url' => 'https://www.youtube.com/@WebcamSydney/live',
            'fallback_video_id' => '5uZa3-RMFos',
        ],
        [
            'name' => 'Mekkah — Masjidil Haram Live 24/7',
            'region' => 'Arab Saudi',
            'location' => 'Mekkah, Arab Saudi',
            'lat' => 21.4225,
            'lng' => 39.8262,
            'handle_url' => 'https://www.youtube.com/@SaudiQuranTv/live',
            'fallback_video_id' => 'IsJTAdC3-Jw',
        ],
        [
            'name' => 'Madinah — Masjid Nabawi Live 24/7',
            'region' => 'Arab Saudi',
            'location' => 'Madinah, Arab Saudi',
            'lat' => 24.4672,
            'lng' => 39.6111,
            'handle_url' => 'https://www.youtube.com/@SaudiSunnahTv/live',
            'fallback_video_id' => 'lsOqkXH9reI',
        ],
        [
            'name' => 'Venesia — Grand Canal Live Cam',
            'region' => 'Italia',
            'location' => 'Venesia, Italia',
            'lat' => 45.4371,
            'lng' => 12.3326,
            'handle_url' => 'https://www.youtube.com/@ILoveYouVenice/live',
            'fallback_video_id' => 'nviU2HYj-Jc',
        ],
        [
            'name' => 'New York — Times Square Live (EarthCam)',
            'region' => 'Amerika Serikat (New York)',
            'location' => 'New York City, USA',
            'lat' => 40.7580,
            'lng' => -73.9855,
            'handle_url' => 'https://www.youtube.com/@EarthCam/live',
            'fallback_video_id' => 'AzQ_2Vi5wWA',
        ],
        [
            'name' => 'Port of Helsinki Live Cam',
            'region' => 'Finlandia',
            'location' => 'Helsinki, Finlandia',
            'lat' => 60.1544,
            'lng' => 24.9206,
            'handle_url' => 'https://www.youtube.com/@PortOfHelsinki/live',
            'fallback_video_id' => '6hPWq2IG08M',
        ],
    ];

    public function portalKey(): string
    {
        return 'global.worldcams';
    }

    public function portalName(): string
    {
        return 'World Iconic City Live Webcams (9 Kota Dunia)';
    }

    public function fetchFeeds(): array
    {
        $items = [];

        foreach (self::CHANNELS as $ch) {
            $videoId = $ch['fallback_video_id'];

            try {
                $response = Http::connectTimeout(5)
                    ->timeout(10)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    ])
                    ->withOptions(['verify' => false])
                    ->get($ch['handle_url']);

                if ($response->successful()) {
                    $html = $response->body();
                    if (str_contains($html, '"isLiveNow":true') && preg_match('/"videoId":"([a-zA-Z0-9_-]{11})"/', $html, $m)) {
                        $videoId = $m[1];
                    }
                }
            } catch (Throwable $e) {
                Log::warning("[CCTV Sync:global.worldcams] Fallback videoId for {$ch['name']}: {$e->getMessage()}");
            }

            $items[] = [
                'name' => $ch['name'],
                'region' => $ch['region'],
                'location' => $ch['location'],
                'source_portal' => $this->portalKey(),
                'category' => 'Publik',
                'stream_url' => "https://www.youtube-nocookie.com/embed/{$videoId}?autoplay=1&mute=1",
                'stream_type' => 'Embed',
                'latitude' => $ch['lat'],
                'longitude' => $ch['lng'],
                'status' => 'Online',
            ];
        }

        return ['items' => $items, 'error' => null];
    }
}
