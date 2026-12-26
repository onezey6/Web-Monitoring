<?php

namespace App\Http\Controllers;

use App\Models\Drone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DroneGpsController extends Controller
{
    /**
     * Render lightweight mobile-first GPS Companion page for the field pilot's phone.
     */
    public function companion(Request $request, string $streamKey): Response
    {
        $token = trim((string) $request->query('t', ''));
        $drone = Drone::query()->where('stream_key', $streamKey)->first();

        if (! $drone || ! Drone::verifyGpsToken($drone->stream_key, $token)) {
            return response('Tautan pelacak GPS pilot tidak valid atau kedaluwarsa.', 403);
        }

        return response()->view('drone.gps-tracker', [
            'drone' => $drone,
            'gpsToken' => $token,
            'updateUrl' => route('drone.gps.push', ['streamKey' => $drone->stream_key]),
        ]);
    }

    /**
     * Accept live GPS telemetry pushes from the field pilot's phone or companion script.
     */
    public function push(Request $request, string $streamKey): JsonResponse
    {
        $token = trim((string) ($request->input('t') ?: $request->header('X-Drone-Gps-Token', '')));
        $drone = Drone::query()->where('stream_key', $streamKey)->first();

        if (! $drone || ! Drone::verifyGpsToken($drone->stream_key, $token)) {
            return response()->json(['message' => 'Token GPS tidak valid.'], 403);
        }

        return $this->persistLocation($request, $drone);
    }

    /**
     * Authenticated Admin endpoint to update drone GPS telemetry manually or via API.
     */
    public function updateAuthenticated(Request $request, Drone $drone): JsonResponse
    {
        return $this->persistLocation($request, $drone);
    }

    private function persistLocation(Request $request, Drone $drone): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'altitude_m' => ['nullable', 'numeric', 'between:-500,15000'],
            'heading_deg' => ['nullable', 'numeric', 'between:0,360'],
            'speed_kmh' => ['nullable', 'numeric', 'between:0,300'],
            'battery_pct' => ['nullable', 'integer', 'between:0,100'],
        ]);

        $drone->update([
            'latitude' => round((float) $validated['latitude'], 7),
            'longitude' => round((float) $validated['longitude'], 7),
            'altitude_m' => isset($validated['altitude_m']) ? round((float) $validated['altitude_m'], 2) : $drone->altitude_m,
            'heading_deg' => isset($validated['heading_deg']) ? (int) round((float) $validated['heading_deg']) % 360 : $drone->heading_deg,
            'speed_kmh' => isset($validated['speed_kmh']) ? round((float) $validated['speed_kmh'], 2) : $drone->speed_kmh,
            'battery_pct' => array_key_exists('battery_pct', $validated) && $validated['battery_pct'] !== null
                ? (int) $validated['battery_pct']
                : $drone->battery_pct,
            'gps_updated_at' => now(),
        ]);

        $fresh = $drone->fresh();

        return response()->json([
            'ok' => true,
            'message' => "Posisi GPS {$fresh->drone_code} diperbarui.",
            'telemetry' => [
                'latitude' => $fresh->latitude,
                'longitude' => $fresh->longitude,
                'altitude_m' => $fresh->altitude_m,
                'heading_deg' => $fresh->heading_deg,
                'speed_kmh' => $fresh->speed_kmh,
                'battery_pct' => $fresh->battery_pct,
                'gps_updated_at' => $fresh->gps_updated_at?->toIso8601String(),
            ],
        ]);
    }
}
