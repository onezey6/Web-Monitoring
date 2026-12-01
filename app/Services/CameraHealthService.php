<?php

namespace App\Services;

use App\Models\Camera;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

class CameraHealthService
{
    /**
     * Probe a collection of cameras concurrently via lightweight streamed GET and update their status
     * without falsely marking rate-limited or cold-starting streams as Offline.
     *
     * @param  Collection<int, Camera>  $cameras
     * @return array{checked: int, online: int, offline: int}
     */
    public function checkBatch(Collection $cameras): array
    {
        if ($cameras->isEmpty()) {
            return ['checked' => 0, 'online' => 0, 'offline' => 0];
        }

        $probeTargets = $cameras->filter(
            fn (Camera $c): bool => str_starts_with(strtolower($c->resolved_stream_url), 'http')
        )->values();

        $online = 0;
        $offline = 0;
        $now = now();

        foreach ($probeTargets->chunk(8) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => $chunk->map(
                fn (Camera $cam) => $pool->as((string) $cam->id)
                    ->connectTimeout(6)
                    ->timeout(14)
                    ->withHeaders(StreamProxyService::upstreamHeadersFor($cam->resolved_stream_url))
                    ->withOptions(['stream' => true, 'verify' => false])
                    ->get($cam->resolved_stream_url)
            )->all());

            foreach ($chunk as $cam) {
                $res = $responses[(string) $cam->id] ?? null;
                $urlLower = strtolower($cam->resolved_stream_url);
                $isAntiBotPortal = str_contains($urlLower, 'cctvnusantara.com')
                    || str_contains($urlLower, '99apps.id');

                if ($res !== null && ! ($res instanceof Throwable)) {
                    $code = $res->status();
                    if ($code >= 200 && $code < 400) {
                        $status = 'Online';
                    } elseif ($isAntiBotPortal && in_array($code, [403, 429, 503], true)) {
                        // Cloudflare / anti-scraper shield rate-limit is NOT a dead camera
                        $status = 'Online';
                    } else {
                        $status = 'Offline';
                    }
                } else {
                    // On cold-start timeout for dynamic token portals, keep Online rather than false Offline
                    $status = $isAntiBotPortal ? 'Online' : 'Offline';
                }

                $cam->update([
                    'status' => $status,
                    'last_checked_at' => $now,
                ]);

                if ($status === 'Online') {
                    $online++;
                } else {
                    $offline++;
                }
            }
        }

        return [
            'checked' => $probeTargets->count(),
            'online' => $online,
            'offline' => $offline,
        ];
    }
}
