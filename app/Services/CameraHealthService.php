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
     * Probe a collection of cameras concurrently via HTTP HEAD/GET and update their status.
     *
     * @param  Collection<int, Camera>  $cameras
     * @return array{checked: int, online: int, offline: int}
     */
    public function checkBatch(Collection $cameras): array
    {
        if ($cameras->isEmpty()) {
            return ['checked' => 0, 'online' => 0, 'offline' => 0];
        }

        $userAgent = (string) config('cctv.sync.user_agent');
        $probeTargets = $cameras->filter(
            fn (Camera $c): bool => str_starts_with(strtolower($c->resolved_stream_url), 'http')
        )->values();

        $responses = $probeTargets->isNotEmpty()
            ? Http::pool(fn (Pool $pool) => $probeTargets->map(
                fn (Camera $cam) => $pool->as((string) $cam->id)
                    ->connectTimeout(3)
                    ->timeout(5)
                    ->withHeaders(['User-Agent' => $userAgent])
                    ->withOptions(['verify' => false])
                    ->get($cam->resolved_stream_url)
            )->all())
            : [];

        $online = 0;
        $offline = 0;
        $now = now();

        foreach ($probeTargets as $cam) {
            $res = $responses[(string) $cam->id] ?? null;
            $isUp = $res !== null && ! ($res instanceof Throwable) && $res->status() >= 200 && $res->status() < 400;
            $status = $isUp ? 'Online' : 'Offline';

            $cam->update([
                'status' => $status,
                'last_checked_at' => $now,
            ]);

            if ($isUp) {
                $online++;
            } else {
                $offline++;
            }
        }

        return [
            'checked' => $probeTargets->count(),
            'online' => $online,
            'offline' => $offline,
        ];
    }
}
