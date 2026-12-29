<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\Drone;
use App\Models\DroneLog;
use App\Models\DroneReport;
use App\Models\DroneShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('Live CCTV')
            ->assertSee('drone-ai-vision.js?v=4')
            ->assertSee('Model: YOLOv8n ONNX (Pro 640px)')
            ->assertSee('Scan: Udara 2×2 (SAHI)')
            ->assertSee('Filter Udara: ON')
            ->assertSee('Kunci Target')
            ->assertSee('AUTO-ZOOM TRACK')
            ->assertSee('MENU AMBIL &amp; DOWNLOAD VIDEO', false)
            ->assertSee('Mulai Rekam Bebas')
            ->assertSee('Hasil Rekaman Video Live Drone');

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
            'http://100.11.3.55:8888/drone/drn-005-testkey/index.m3u8*' => Http::response(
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
            'http://100.11.3.55:8888/drone/drone01-alpha/index.m3u8*' => Http::response(
                "#EXTM3U\n#EXT-X-VERSION:3\n#EXTINF:2.0,\nseg001.ts\n",
                200,
                ['Content-Type' => 'application/vnd.apple.mpegurl']
            ),
            'http://100.11.3.55:8888/drone/drone02-bravo/index.m3u8*' => Http::response('Not found', 404),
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
        $this->assertDatabaseHas('drone_logs', [
            'drone_id' => $activeDrone->id,
            'log_type' => 'flight_session',
            'ended_at' => null,
        ]);
    }

    public function test_drone_operation_logs_incident_recording_and_csv_export(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'pilot_name' => 'Tim Udara 01',
            'sector_mission' => 'Ring 1 Monas',
            'status' => 'Standby',
        ]);

        // Transition Standby -> Live -> Standby automatically creates and closes a flight_session log
        $this->actingAs($admin)->patchJson("/api/drones/{$drone->id}/status", ['status' => 'Live'])->assertOk();
        $this->assertSame(1, DroneLog::query()->where('drone_id', $drone->id)->where('log_type', 'flight_session')->whereNull('ended_at')->count());

        $this->actingAs($admin)->patchJson("/api/drones/{$drone->id}/status", ['status' => 'Standby'])->assertOk();
        $this->assertSame(1, DroneLog::query()->where('drone_id', $drone->id)->where('log_type', 'flight_session')->whereNotNull('ended_at')->count());

        // Viewer cannot record incidents, Admin can
        $this->actingAs($viewer)->postJson("/api/drones/{$drone->id}/logs", [
            'severity' => 'warning',
            'note' => 'Blocked viewer note',
        ])->assertForbidden();

        $this->actingAs($admin)->postJson("/api/drones/{$drone->id}/logs", [
            'severity' => 'critical',
            'sector_mission' => 'Gerbang Utama Monas',
            'note' => 'Kepadatan massa terpantau dari udara',
        ])->assertCreated();

        // Both Admin and Viewer can list and export CSV
        $this->actingAs($viewer)->getJson('/api/drone-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $csv = $this->actingAs($viewer)->get('/api/drone-logs/export');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('Kepadatan massa terpantau dari udara', $csv->streamedContent());
    }

    public function test_expiring_guest_share_links_lifecycle_and_public_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drone01-sharetest',
            'status' => 'Live',
        ]);

        // Viewer cannot generate share links
        $this->actingAs($viewer)->postJson("/api/drones/{$drone->id}/share-links", [
            'expires_in_minutes' => 60,
        ])->assertForbidden();

        // Admin generates a 2-hour temporary share link
        $created = $this->actingAs($admin)->postJson("/api/drones/{$drone->id}/share-links", [
            'label' => 'Pimpinan Ops Ring 1',
            'expires_in_minutes' => 120,
        ]);
        $created->assertCreated()
            ->assertJsonPath('link.active', true)
            ->assertJsonPath('link.label', 'Pimpinan Ops Ring 1');

        $token = (string) $created->json('link.token');
        $linkId = (int) $created->json('link.id');

        // Unauthenticated guest can open the active share viewer page and increment view count
        $this->get("/drone/share/{$token}")
            ->assertOk()
            ->assertSee('DRN-001')
            ->assertSee('Pimpinan Ops Ring 1');

        $this->assertSame(1, (int) DroneShareLink::query()->find($linkId)?->views_count);

        // Admin revokes share link -> guest immediately gets 410 Gone
        $this->actingAs($admin)->deleteJson("/api/drone-share-links/{$linkId}")
            ->assertOk()
            ->assertJsonPath('link.active', false);

        $this->get("/drone/share/{$token}")
            ->assertStatus(410)
            ->assertSee('Link Pantau Sementara Tidak Aktif');

        $this->get("/drone/share/{$token}/stream")->assertForbidden();
    }

    public function test_mediamtx_http_auth_enforces_registered_publish_signed_read_and_active_share_links(): void
    {
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drn-001-secretkey',
            'status' => 'Live',
        ]);

        // 1. Registered drone can publish RTMP; unregistered random path is rejected
        $this->postJson('/api/mediamtx/auth', [
            'action' => 'publish',
            'path' => 'drone/drn-001-secretkey',
            'protocol' => 'rtmp',
        ])->assertOk();

        $this->postJson('/api/mediamtx/auth', [
            'action' => 'publish',
            'path' => 'drone/unknown-hijack-key',
            'protocol' => 'rtmp',
        ])->assertUnauthorized();

        // 2. Direct stranger read without mt/st token is strictly rejected (401)
        $this->postJson('/api/mediamtx/auth', [
            'action' => 'read',
            'path' => 'drone/drn-001-secretkey',
            'protocol' => 'webrtc',
            'query' => '',
        ])->assertUnauthorized();

        // 3. Logged-in signed playback token (mt) is authorized
        $validMt = Drone::generatePlaybackToken('drn-001-secretkey', 600);
        $this->postJson('/api/mediamtx/auth', [
            'action' => 'read',
            'path' => 'drone/drn-001-secretkey',
            'protocol' => 'webrtc',
            'query' => 'mt='.urlencode($validMt),
        ])->assertOk();

        // Token bound to another stream key must fail
        $this->postJson('/api/mediamtx/auth', [
            'action' => 'read',
            'path' => 'drone/other-drone-key',
            'protocol' => 'webrtc',
            'query' => 'mt='.urlencode($validMt),
        ])->assertUnauthorized();

        // 4. Active expiring share link token (st) is authorized, revoked share link is rejected
        $shareLink = DroneShareLink::query()->create([
            'drone_id' => $drone->id,
            'token' => DroneShareLink::generateToken(),
            'label' => 'Komandan Ops',
            'expires_at' => now()->addHour(),
        ]);

        $this->postJson('/api/mediamtx/auth', [
            'action' => 'read',
            'path' => 'drone/drn-001-secretkey',
            'protocol' => 'webrtc',
            'query' => 'st='.$shareLink->token,
        ])->assertOk();

        $shareLink->update(['revoked_at' => now()]);

        $this->postJson('/api/mediamtx/auth', [
            'action' => 'read',
            'path' => 'drone/drn-001-secretkey',
            'protocol' => 'webrtc',
            'query' => 'st='.$shareLink->token,
        ])->assertUnauthorized();
    }

    public function test_sync_live_uses_fast_mediamtx_v3_paths_api_when_configured(): void
    {
        config(['cctv.drone.mediamtx_api_url' => 'https://live.monitorbos.id/_mtx_api']);

        $viewer = User::factory()->create(['role' => 'viewer']);
        $liveDrone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drone01-api',
            'status' => 'Standby',
        ]);
        $idleDrone = Drone::factory()->create([
            'drone_code' => 'DRN-002',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => 'drone02-api',
            'status' => 'Live',
        ]);

        Http::fake([
            'https://live.monitorbos.id/_mtx_api/v3/paths/list' => Http::response([
                'items' => [
                    ['name' => 'drone/drone01-api', 'ready' => true],
                    ['name' => 'drone/drone02-api', 'ready' => false],
                ],
            ], 200),
        ]);

        $this->actingAs($viewer)->postJson('/api/drones/sync-live')
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('kpi.live', 1)
            ->assertJsonPath('kpi.standby', 1);

        $this->assertSame('Live', $liveDrone->fresh()->status);
        $this->assertSame('Standby', $idleDrone->fresh()->status);
    }

    public function test_pilot_gps_companion_updates_drone_telemetry_and_blocks_invalid_tokens(): void
    {
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'stream_key' => 'drone01-gpstest',
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
        ]);

        $validToken = Drone::generateGpsToken($drone->stream_key);

        // Invalid token must be rejected
        $this->get("/drone/gps/{$drone->stream_key}?t=invalidtoken")->assertForbidden();
        $this->postJson("/drone/gps/{$drone->stream_key}", [
            't' => 'invalidtoken',
            'latitude' => -6.2001,
            'longitude' => 106.8166,
        ])->assertForbidden();

        // Valid signed companion page opens cleanly and pushes live telemetry
        $this->get("/drone/gps/{$drone->stream_key}?t={$validToken}")
            ->assertOk()
            ->assertSee('Pilot GPS Companion');

        $this->postJson("/drone/gps/{$drone->stream_key}", [
            't' => $validToken,
            'latitude' => -6.2012345,
            'longitude' => 106.8212345,
            'altitude_m' => 125.5,
            'heading_deg' => 180,
            'speed_kmh' => 34.2,
            'battery_pct' => 78,
        ])->assertOk()->assertJsonPath('ok', true);

        $fresh = $drone->fresh();
        $this->assertEqualsWithDelta(-6.2012345, (float) $fresh->latitude, 0.0001);
        $this->assertSame(180, $fresh->heading_deg);
        $this->assertSame(78, $fresh->battery_pct);
        $this->assertNotNull($fresh->gps_updated_at);
    }

    public function test_login_audit_logs_record_auth_events_and_restrict_access_to_admins(): void
    {
        $admin = User::factory()->create([
            'email' => 'audit-admin@example.com',
            'password' => 'SecretPass123!',
            'role' => 'admin',
        ]);
        $viewer = User::factory()->create(['role' => 'viewer']);

        // Failed login attempt is audited
        $this->postJson('/login', [
            'email' => 'audit-admin@example.com',
            'password' => 'WrongPassword!',
        ])->assertUnprocessable();

        // Successful login is audited
        $this->postJson('/login', [
            'email' => 'audit-admin@example.com',
            'password' => 'SecretPass123!',
        ])->assertOk();

        // Viewer cannot read audit logs
        $this->actingAs($viewer)->getJson('/api/audit-logs')->assertForbidden();

        // Admin can read and export CSV
        $this->actingAs($admin)->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $csv = $this->actingAs($admin)->get('/api/audit-logs/export');
        $csv->assertOk();
        $this->assertStringContainsString('audit-admin@example.com', $csv->streamedContent());
    }

    public function test_admin_can_generate_situation_report_with_ai_stats_and_private_evidence_snapshot(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);
        $drone = Drone::factory()->create([
            'drone_code' => 'DRN-001',
            'name' => 'Drone 01 Alpha',
            'pilot_name' => 'Tim Udara 01',
            'sector_mission' => 'Patroli Demo Depan Gedung DPR',
            'latitude' => -6.2096,
            'longitude' => 106.8001,
        ]);

        // Valid tiny PNG padded above 100 bytes for snapshot validation
        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=').str_repeat('0', 80);
        $dataUri = 'data:image/png;base64,'.base64_encode($pngBinary);

        // Viewer cannot create situation report
        $this->actingAs($viewer)->postJson("/api/drones/{$drone->id}/reports", [
            'title' => 'Blocked Viewer Report',
            'situation_status' => 'KONDUSIF',
            'summary_narrative' => 'Tidak diizinkan.',
        ])->assertForbidden();

        // Admin creates AI situation report with snapshot evidence
        $created = $this->actingAs($admin)->postJson("/api/drones/{$drone->id}/reports", [
            'title' => 'Pemantauan Udara — Demo Gedung DPR',
            'situation_status' => 'SIAGA_PADAT',
            'people_current' => 38,
            'people_peak' => 54,
            'people_avg' => 41.5,
            'vehicles_current' => 12,
            'vehicles_peak' => 18,
            'crowd_alerts_count' => 3,
            'ai_mode' => 'object',
            'monitoring_duration_seconds' => 420,
            'summary_narrative' => 'Terpantau konsentrasi massa di pintu utama dengan pergerakan tertib namun padat.',
            'recommendations' => 'Siagakan personel pengaturan lalu lintas di sisi timur.',
            'snapshots' => [$dataUri],
        ]);

        $created->assertCreated()
            ->assertJsonPath('report.situation_status', 'SIAGA_PADAT')
            ->assertJsonPath('report.people_peak', 54)
            ->assertJsonPath('report.evidence_count', 1);

        $reportId = (int) $created->json('report.id');
        $report = DroneReport::query()->findOrFail($reportId);

        // Cross-referenced into drone_logs automatically
        $this->assertDatabaseHas('drone_logs', [
            'drone_id' => $drone->id,
            'log_type' => 'incident',
            'severity' => 'warning',
        ]);

        // Unauthenticated users cannot access print view or evidence photos
        auth()->logout();
        $this->get("/drone/reports/{$report->id}/print")->assertRedirect('/login');
        $this->get("/drone/reports/{$report->id}/evidence/0")->assertRedirect('/login');

        // Authenticated Viewer & Admin can open A4 print view and private evidence image
        $this->actingAs($viewer)->get("/drone/reports/{$report->id}/print")
            ->assertOk()
            ->assertSee($report->report_number)
            ->assertSee('Pemantauan Udara — Demo Gedung DPR')
            ->assertSee('54');

        $this->actingAs($viewer)->get("/drone/reports/{$report->id}/evidence/0")->assertOk();
        $this->actingAs($viewer)->getJson('/api/drone-reports')->assertOk()->assertJsonCount(1, 'data');

        // Admin deletes report and removes evidence files
        $storedPath = $report->snapshot_paths[0];
        $this->assertTrue(Storage::disk('local')->exists($storedPath));
        $this->actingAs($admin)->deleteJson("/api/drone-reports/{$report->id}")->assertOk();
        $this->assertDatabaseMissing('drone_reports', ['id' => $report->id]);
        $this->assertFalse(Storage::disk('local')->exists($storedPath));
    }

    public function test_drone_and_fpv_simulator_requires_auth_and_renders_for_admin_and_viewer(): void
    {
        $this->get('/drone/simulator')->assertRedirect('/login');

        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->actingAs($admin)
            ->get('/drone')
            ->assertOk()
            ->assertSee('Simulator FPV');

        foreach ([$admin, $viewer] as $user) {
            $this->actingAs($user)
                ->get('/drone/simulator')
                ->assertOk()
                ->assertSee('Simulator Drone')
                ->assertSee('drone-sim-cinematic-fx.js')
                ->assertSee('drone-fpv-simulator.js')
                ->assertSee('COLOUR GRADE')
                ->assertSee('Mako Gegana Kelapa Dua')
                ->assertSee('Mavic GPS')
                ->assertSee('FPV Acro')
                ->assertSee('DJI Mavic 2 Enterprise');
        }
    }
}
