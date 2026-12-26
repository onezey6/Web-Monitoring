<?php

namespace App\Http\Controllers;

use App\Models\Drone;
use App\Models\DroneShareLink;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MediaMtxAuthController extends Controller
{
    /**
     * Authorize MediaMTX publish/read requests against Laravel's drone registry,
     * signed logged-in playback tokens (mt), and active expiring share links (st).
     */
    public function __invoke(Request $request): Response
    {
        $action = strtolower(trim((string) $request->input('action', '')));
        $path = trim((string) $request->input('path', ''), '/');
        $query = trim((string) $request->input('query', ''));
        $ip = trim((string) $request->input('ip', ''));
        $password = (string) $request->input('password', '');

        if ($action === 'api') {
            $secret = Drone::signingSecret();
            if ($secret !== '' && hash_equals($secret, $password)) {
                return response('OK', 200);
            }

            return response('Unauthorized', 401);
        }

        $app = trim((string) config('cctv.drone.rtmp_app', 'drone'), '/');
        $pattern = '#^'.preg_quote($app, '#').'/([a-zA-Z0-9_-]+)$#';

        if (preg_match($pattern, $path, $matches) !== 1) {
            return response('Unauthorized', 401);
        }

        $streamKey = $matches[1];

        if ($action === 'publish') {
            $exists = Drone::query()
                ->where('stream_mode', 'RTMP_INGEST')
                ->where('stream_key', $streamKey)
                ->exists();

            return $exists ? response('OK', 200) : response('Unauthorized', 401);
        }

        if (in_array($action, ['read', 'playback'], true)) {
            parse_str(ltrim($query, '?'), $params);

            $signedToken = isset($params['mt']) && is_string($params['mt']) ? trim($params['mt']) : '';
            if ($signedToken !== '' && Drone::verifyPlaybackToken($streamKey, $signedToken)) {
                $exists = Drone::query()->where('stream_key', $streamKey)->exists();

                return $exists ? response('OK', 200) : response('Unauthorized', 401);
            }

            $shareToken = isset($params['st']) && is_string($params['st']) ? trim($params['st']) : '';
            if ($shareToken !== '') {
                $shareLink = DroneShareLink::query()
                    ->with('drone:id,stream_key')
                    ->where('token', $shareToken)
                    ->first();

                if (
                    $shareLink !== null
                    && $shareLink->isActive()
                    && $shareLink->drone !== null
                    && $shareLink->drone->stream_key === $streamKey
                ) {
                    return response('OK', 200);
                }
            }

            return response('Unauthorized', 401);
        }

        return response('Unauthorized', 401);
    }
}
