<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Services\StreamProxyService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StreamProxyController extends Controller
{
    public function __construct(
        private readonly StreamProxyService $streamProxyService
    ) {}

    public function __invoke(Request $request, Camera $camera): Response|StreamedResponse
    {
        if ($request->hasSession()) {
            $request->session()->save();
        }

        try {
            $requestedUrl = $request->query('url');

            return $this->streamProxyService->proxy(
                $camera,
                is_string($requestedUrl) ? $requestedUrl : null
            );
        } catch (Throwable $e) {
            return response($e->getMessage(), 403)
                ->header('Access-Control-Allow-Origin', '*');
        }
    }
}
