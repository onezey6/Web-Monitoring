<?php

namespace App\Http\Controllers;

use App\Models\DroneShareLink;
use App\Services\StreamProxyService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DroneShareController extends Controller
{
    public function __construct(
        private readonly StreamProxyService $streamProxyService
    ) {}

    public function show(string $token): Response
    {
        $shareLink = DroneShareLink::query()
            ->with('drone')
            ->where('token', $token)
            ->first();

        if (! $shareLink || ! $shareLink->drone || ! $shareLink->isActive()) {
            return response()->view('drone.share', [
                'shareLink' => $shareLink,
                'drone' => null,
                'expired' => true,
            ], 410);
        }

        $shareLink->increment('views_count');

        return response()->view('drone.share', [
            'shareLink' => $shareLink->fresh(),
            'drone' => $shareLink->drone,
            'expired' => false,
            'streamProxyUrl' => route('drone.share.stream', ['token' => $shareLink->token]),
            'webrtcWhepUrl' => $shareLink->drone->shareWebrtcWhepUrl($shareLink->token),
        ]);
    }

    public function stream(Request $request, string $token): Response|StreamedResponse
    {
        $shareLink = DroneShareLink::query()
            ->with('drone')
            ->where('token', $token)
            ->first();

        if (! $shareLink || ! $shareLink->drone || ! $shareLink->isActive()) {
            return response('Link pantau sementara sudah kedaluwarsa atau dicabut.', 403)
                ->header('Access-Control-Allow-Origin', '*');
        }

        try {
            $requestedUrl = $request->query('url');

            return $this->streamProxyService->proxyDrone(
                $shareLink->drone,
                is_string($requestedUrl) ? $requestedUrl : null,
                route('drone.share.stream', ['token' => $shareLink->token])
            );
        } catch (Throwable $e) {
            return response($e->getMessage(), 403)
                ->header('Access-Control-Allow-Origin', '*');
        }
    }
}
