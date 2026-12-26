<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\Drone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DroneMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_drone_portal_or_endpoints(): void
    {
        $this->get('/drone')->assertRedirect('/login');
        $this->getJson('/api/drones')->assertUnauthorized();
        $this->postJson('/api/drones', [])->assertUnauthorized();
        $this->get('/proxy/drone-stream/1')->assertRedirect('/login');
    }

    public function test_admin_can_manage_drone_units_and_drones_stay_isolated_from_cctv_cameras(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/drone')
            ->assertOk()
            ->assertSee('Live Drone Portal')
            ->assertSee('Live CCTV');

        // Create DJI Mavic 2 Enterprise in RTMP_INGEST mode
        $create = $this->actingAs($admin)->postJson('/api/drones', [
            'name' => 'Mavic 2 Enterprise #1',
            'drone_model' => 'DJI Mavic 2 Enterprise',
            'pilot_name' => 'Tim Udara 01',
            'sector_mission' => 'Patroli Sekitar Monas',
            'stream_mode' => 'RTMP_INGEST',
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
        ]);

        $create->assertCreated()
            ->assertJsonPath('drone.drone_code', 'DRN-001')
            ->assertJsonPath('drone.drone_model', 'DJI Mavic 2 Enterprise')
            ->assertJsonPath('drone.stream_mode', 'RTMP_INGEST');

        $droneId = (int) $create->json('drone.id');
        $initialKey = (string) $create->json('drone.stream_key');
        $this->assertStringContainsString("rtmp://100.11.3.55:1935/drone/{$initialKey}", (string) $create->json('drone.rtmp_ingest_url'));
        $this->assertStringContainsString("/drone/{$initialKey}/index.m3u8", (string) $create->json('drone.hls_playback_url'));

        // Verify strict isolation: drones do NOT appear in CCTV cameras table or API
        $this->assertSame(0, Camera::query()->count());
        $this->actingAs($admin)->getJson('/api/cameras')->assertOk()->assertJsonCount(0, 'data');

        // Update drone metadata & status
        $this->actingAs($admin)->putJson("/api/drones/{$droneId}", [
            'name' => 'Mavic 2 Enterprise #1 (Updated)',
            'drone_model' => 'DJI Mavic 2 Enterprise Advanced',
            'pilot_name' => 'Tim Udara Alpha',
            'sector_mission' => 'Pengamanan DPR/MPR',
            'stream_mode' => 'RTMP_INGEST',
            'status' => 'Live',
        ])->assertOk()
            ->assertJsonPath('drone.name', 'Mavic 2 Enterprise #1 (Updated)')
            ->assertJsonPath('drone.status', 'Live');

        // Quick status toggle
        $this->actingAs($admin)->patchJson("/api/drones/{$droneId}/status", [
            'status' => 'Standby',
        ])->assertOk()->assertJsonPath('drone.status', 'Standby');

        // Regenerate stream key produces a new secret key
        $regen = $this->actingAs($admin)->postJson("/api/drones/{$droneId}/regenerate-key");
        $regen->assertOk();
        $this->assertNotSame($initialKey, $regen->json('drone.stream_key'));

        // Delete drone unit
        $this->actingAs($admin)->deleteJson("/api/drones/{$droneId}")->assertOk();
        $this->assertDatabaseMissing('drones', ['id' => $droneId]);
    }

    public function test_viewer_can_watch_drone_portal_but_cannot_mutate_drone_units(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $drone = Drone::factory()->create(['drone_code' => 'DRN-001', 'status' => 'Live']);

        $this->actingAs($viewer)->get('/drone')->assertOk()->assertSee('Live Drone Portal');
        $this->actingAs($viewer)->getJson('/api/drones')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($viewer)->postJson('/api/drones', [
            'name' => 'Unauthorized Drone',
            'stream_mode' => 'RTMP_INGEST',
        ])->assertForbidden();

        $this->actingAs($viewer)->putJson("/api/drones/{$drone->id}", [
            'name' => 'Edited By Viewer',
            'stream_mode' => 'RTMP_INGEST',
        ])->assertForbidden();

        $this->actingAs($viewer)->patchJson("/api/drones/{$drone->id}/status", [
            'status' => 'Offline',
        ])->assertForbidden();

        $this->actingAs($viewer)->postJson("/api/drones/{$drone->id}/regenerate-key")->assertForbidden();
        $this->actingAs($viewer)->deleteJson("/api/drones/{$drone->id}")->assertForbidden();
    }

    public function test_custom_stream_validation_and_youtube_live_embed_normalization(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Missing custom_stream_url in HLS mode must fail validation
        $this->actingAs($admin)->postJson('/api/drones', [
            'name' => 'Drone HLS Invalid',
            'stream_mode' => 'HLS',
        ])->assertUnprocessable()->assertJsonValidationErrors('custom_stream_url');

        // YouTube Live Unlisted URL normalizes to embed URL
        $yt = $this->actingAs($admin)->postJson('/api/drones', [
            'name' => 'Drone Cadangan YouTube',
            'drone_model' => 'DJI Mavic 3',
            'stream_mode' => 'YOUTUBE_EMBED',
            'custom_stream_url' => 'https://www.youtube.com/live/dQw4w9WgXcQ?si=test',
        ]);

        $yt->assertCreated()
            ->assertJsonPath('drone.resolved_playback_url', 'https://www.youtube.com/embed/dQw4w9WgXcQ?autoplay=1&mute=1&playsinline=1&rel=0');
    }

    public function test_drone_stream_proxy_enforces_ssrf_and_rewrites_m3u8_and_probe_detects_live_signal(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-005',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drn-005-testkey',
            'status' => 'Standby',
        ]);

        Http::fake([
            'http://100.11.3.55:8888/drone/drn-005-testkey/index.m3u8' => Http::response(
                "#EXTM3U\n#EXT-X-VERSION:3\n#EXTINF:1.0,\nseg001.ts\n",
                200,
                ['Content-Type' => 'application/vnd.apple.mpegurl']
            ),
        ]);

        // Blocked SSRF origin must return 403
        $this->actingAs($admin)
            ->get("/proxy/drone-stream/{$drone->id}?url=".urlencode('http://169.254.169.254/latest/meta-data/'))
            ->assertForbidden();

        // Legitimate MediaMTX playlist proxies cleanly and rewrites segment URL through drone proxy
        $proxyRes = $this->actingAs($admin)->get("/proxy/drone-stream/{$drone->id}");
        $proxyRes->assertOk();
        $this->assertStringContainsString("/proxy/drone-stream/{$drone->id}?url=", $proxyRes->getContent());
        $this->assertStringContainsString('seg001.ts', $proxyRes->getContent());

        // Probe detects active #EXTM3U manifest and promotes Standby -> Live
        $this->actingAs($admin)
            ->postJson("/api/drones/{$drone->id}/probe")
            ->assertOk()
            ->assertJsonPath('reachable', true)
            ->assertJsonPath('drone.status', 'Live');
    }

    public function test_sync_live_automatically_updates_live_and_standby_drone_statuses_and_kpi(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);

        $activeDrone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drone01-alpha',
            'status' => 'Standby',
        ]);

        $stoppedDrone = Drone::factory()->create([
            'drone_code' => 'DRN-002',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drone02-bravo',
            'status' => 'Live',
        ]);

        Http::fake([
            'http://100.11.3.55:8888/drone/drone01-alpha/index.m3u8' => Http::response(
                "#EXTM3U\n#EXT-X-VERSION:3\n#EXTINF:2.0,\nseg001.ts\n",
                200,
                ['Content-Type' => 'application/vnd.apple.mpegurl']
            ),
            'http://100.11.3.55:8888/drone/drone02-bravo/index.m3u8' => Http::response('Not found', 404),
        ]);

        $response = $this->actingAs($viewer)->postJson('/api/drones/sync-live');

        $response->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('kpi.total', 2)
            ->assertJsonPath('kpi.live', 1)
            ->assertJsonPath('kpi.standby', 1)
            ->assertJsonPath('newly_live_ids.0', $activeDrone->id)
            ->assertJsonPath('newly_standby_ids.0', $stoppedDrone->id);

        $this->assertSame('Live', $activeDrone->fresh()->status);
        $this->assertSame('Standby', $stoppedDrone->fresh()->status);
    }
}
