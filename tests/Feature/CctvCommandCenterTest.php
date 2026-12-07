<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\User;
use App\Services\CameraCodeService;
use App\Services\CameraDeduplicationService;
use App\Services\StreamProxyService;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class CctvCommandCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_access_is_blocked_and_register_is_disabled(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/cameras')->assertUnauthorized();
        $this->postJson('/api/sync/sources')->assertUnauthorized();
        $this->get('/proxy/stream/1')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
    }

    public function test_admin_can_login_and_rate_limiter_blocks_after_five_failed_attempts(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@cctv-command.local',
            'password' => Hash::make('SecretPass123!'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'admin@cctv-command.local',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt is rate-limited
        $response = $this->post('/login', [
            'email' => 'admin@cctv-command.local',
            'password' => 'SecretPass123!',
        ]);
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        // Different IP / fresh user can login
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('CCTV Command Center');
    }

    public function test_camera_code_service_uses_max_plus_one_not_count(): void
    {
        $codeService = app(CameraCodeService::class);
        $dedupService = app(CameraDeduplicationService::class);
        $ym = now()->format('Ym');

        $c1 = $dedupService->storeOrMerge([
            'name' => 'Kamera Satu',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'jakcctv',
            'stream_url' => 'https://example.com/cam1.m3u8',
            'location' => 'Jakarta Pusat',
        ])['camera'];

        $c2 = $dedupService->storeOrMerge([
            'name' => 'Kamera Dua',
            'category' => 'Publik',
            'region' => 'Batam',
            'source_portal' => 'matanya.batam',
            'stream_url' => 'https://example.com/cam2.m3u8',
            'location' => 'Batam Center',
        ])['camera'];

        $this->assertSame("CAM-{$ym}-001", $c1->camera_code);
        $this->assertSame("CAM-{$ym}-002", $c2->camera_code);

        // Delete #1; next code must still be 003 (MAX + 1), NOT 002 (count + 1)
        $c1->delete();
        $this->assertSame("CAM-{$ym}-003", $codeService->generateNextCode());
    }

    public function test_three_layer_deduplication_merges_into_backup_urls(): void
    {
        config(['cctv.deduplication.merge_distinct_urls' => true]);
        $dedupService = app(CameraDeduplicationService::class);

        $first = $dedupService->storeOrMerge([
            'name' => 'CCTV Simpang Bundaran HI',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'jakcctv',
            'stream_url' => 'https://cdn.jakcctv.id/hi/playlist.m3u8?token=abc123',
            'latitude' => -6.1950000,
            'longitude' => 106.8230000,
            'location' => 'Bundaran HI',
        ]);
        $this->assertSame('created', $first['action']);

        // Layer 1: Same URL with different ephemeral token & scheme
        $dup1 = $dedupService->storeOrMerge([
            'name' => 'Kamera Beda Nama',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_url' => 'http://cdn.jakcctv.id/hi/playlist.m3u8?token=xyz999',
            'location' => 'Thamrin',
        ]);
        $this->assertSame('merged', $dup1['action']);

        // Layer 2: Fuzzy name match in same region
        $dup2 = $dedupService->storeOrMerge([
            'name' => 'Kamera Jl Bundaran HI DKI Jakarta',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'trafik.live',
            'stream_url' => 'https://stream.trafik.live/bundaran-hi.m3u8',
            'location' => 'Bundaran HI',
        ]);
        $this->assertSame('merged', $dup2['action']);

        // Layer 3: GPS within 50m
        $dup3 = $dedupService->storeOrMerge([
            'name' => 'Titik Pantau Monas Selatan',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'cctvnusantara',
            'stream_url' => 'https://nusantara.id/hi-alt.m3u8',
            'latitude' => -6.1950500,
            'longitude' => 106.8230500,
            'location' => 'Thamrin',
        ]);
        $this->assertSame('merged', $dup3['action']);

        $this->assertSame(1, Camera::count());
        $cam = Camera::first();
        $this->assertCount(2, $cam->backup_urls);
    }

    public function test_universal_stream_input_extracts_iframe_detects_rtsp_and_blocks_xss(): void
    {
        $dedupService = app(CameraDeduplicationService::class);

        $iframe = $dedupService->parseUniversalStreamInput('<iframe src="https://player.example.com/embed/12" width="600"></iframe>');
        $this->assertSame('https://player.example.com/embed/12', $iframe['stream_url']);
        $this->assertSame('Embed', $iframe['stream_type']);

        $rtsp = $dedupService->parseUniversalStreamInput('rtsp://admin:pass@192.168.1.50:554/stream1');
        $this->assertSame('RTSP_BRIDGE', $rtsp['stream_type']);

        $this->expectException(InvalidArgumentException::class);
        $dedupService->parseUniversalStreamInput('javascript:alert(1)');
    }

    public function test_stream_proxy_blocks_ssrf_to_unregistered_hosts(): void
    {
        $dedupService = app(CameraDeduplicationService::class);
        $proxyService = app(StreamProxyService::class);

        $cam = $dedupService->storeOrMerge([
            'name' => 'Proxy Test Cam',
            'category' => 'Publik',
            'region' => 'Jakarta',
            'source_portal' => 'jakcctv',
            'stream_url' => 'https://allowed-cctv.example.com/live/cam1.m3u8',
            'location' => 'Jakarta',
        ])['camera'];

        $this->assertTrue($proxyService->isAllowedForCamera($cam, 'https://allowed-cctv.example.com/live/seg01.ts'));
        $this->assertFalse($proxyService->isAllowedForCamera($cam, 'http://169.254.169.254/latest/meta-data/'));

        $this->expectException(RuntimeException::class);
        $proxyService->proxy($cam, 'http://127.0.0.1:3306/');
    }

    public function test_command_center_pin_map_points_and_incidents_work_behind_auth(): void
    {
        $admin = User::factory()->create();
        $dedupService = app(CameraDeduplicationService::class);

        $cam = $dedupService->storeOrMerge([
            'name' => 'Monas Radar Cam',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'cctvnusantara',
            'stream_url' => 'https://example.com/monas.m3u8',
            'latitude' => -6.175392,
            'longitude' => 106.827153,
            'location' => 'Monas Jakarta Pusat',
        ])['camera'];

        $this->actingAs($admin)
            ->patchJson("/api/cameras/{$cam->id}/pin")
            ->assertOk()
            ->assertJsonPath('camera.is_pinned', true);

        $this->actingAs($admin)
            ->getJson('/api/cameras?category=Favorit')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras/map-points?category=Sekitar%20Monas')
            ->assertOk()
            ->assertJsonCount(1, 'points')
            ->assertJsonPath('points.0.camera_code', $cam->camera_code);

        $this->actingAs($admin)
            ->postJson("/api/cameras/{$cam->id}/incidents", [
                'severity' => 'warning',
                'note' => 'Kepadatan arus lalu lintas terpantau meningkat.',
            ])
            ->assertCreated()
            ->assertJsonPath('incidents_count', 1);

        $this->actingAs($admin)
            ->getJson("/api/cameras/{$cam->id}/incidents")
            ->assertOk()
            ->assertJsonCount(1, 'incidents');
    }

    public function test_distinct_streams_appear_as_standalone_cards_and_split_backups_unmerges_existing(): void
    {
        $dedupService = app(CameraDeduplicationService::class);

        $parent = $dedupService->storeOrMerge([
            'name' => 'Simpang Sultan Agung',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_url' => 'https://example.com/cam-main.m3u8',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'location' => 'Jakarta Selatan',
        ]);
        $this->assertSame('created', $parent['action']);

        // Identical URL (Layer 1) still deduplicates even when merge_distinct_urls is false
        $identical = $dedupService->storeOrMerge([
            'name' => 'Simpang Sultan Agung',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_url' => 'http://example.com/cam-main.m3u8?token=abc',
            'location' => 'Jakarta Selatan',
        ]);
        $this->assertSame('merged', $identical['action']);

        // Distinct URL at exact same spot creates a standalone dashboard card
        $distinct = $dedupService->storeOrMerge([
            'name' => 'Simpang Sultan Agung',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_url' => 'https://cdn.example.com/Sudirman_Selatan.stream/playlist.m3u8',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'location' => 'Jakarta Selatan',
        ]);
        $this->assertSame('created', $distinct['action']);
        $this->assertSame(2, Camera::count());

        // Legacy backup_urls are unmerged into standalone cards cleanly
        $parent['camera']->update([
            'backup_urls' => [
                [
                    'source_portal' => 'jakcctv',
                    'stream_type' => 'Embed',
                    'stream_url' => 'https://embed.example.com/cam/99',
                ],
                [
                    'source_portal' => 'rtrw.site',
                    'stream_type' => 'HLS',
                    'stream_url' => 'https://example.com/cam-main.m3u8', // exact duplicate URL skipped
                ],
            ],
        ]);

        $this->artisan('cctv:split-backups')->assertSuccessful();

        $this->assertSame(3, Camera::count());
        $this->assertSame([], $parent['camera']->fresh()->backup_urls);
    }

    public function test_clean_mirrors_removes_cross_format_duplicates_and_fixes_generic_names(): void
    {
        $dedupService = app(CameraDeduplicationService::class);

        $embedCam = $dedupService->storeOrMerge([
            'name' => '501941 JKP SATPOLPP JL MH THAMRIN C02 CCTV 02',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_type' => 'Embed',
            'stream_url' => 'https://dki-jkt.balitower.co.id:7028/501941_JKP_SATPOLPP_JL.-MH.-THAMRIN-C02_CCTV-02/embed.html',
            'latitude' => -6.1944,
            'longitude' => 106.8229,
            'location' => 'Bundaran HI',
        ])['camera'];

        // Attempting to sync the HLS mirror now is automatically caught as same channel
        $autoBlocked = $dedupService->storeOrMerge([
            'name' => 'Index',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_type' => 'HLS',
            'stream_url' => 'https://dki-jkt.balitower.co.id:7028/501941_JKP_SATPOLPP_JL.-MH.-THAMRIN-C02_CCTV-02/index.m3u8',
            'location' => 'Bundaran HI',
        ]);
        $this->assertSame('merged', $autoBlocked['action']);

        // Simulate legacy mirror rows already existing in DB + generic name row
        $hlsMirror = Camera::create([
            'camera_code' => 'CAM-202611-9001',
            'fingerprint' => hash('sha256', 'mirror-hls'),
            'name' => 'Index',
            'normalized_name' => 'index',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_type' => 'HLS',
            'stream_url' => 'https://dki-jkt.balitower.co.id:7028/501941_JKP_SATPOLPP_JL.-MH.-THAMRIN-C02_CCTV-02/index.m3u8',
            'backup_urls' => [],
            'location' => 'Bundaran HI',
            'status' => 'Online',
        ]);
        $standaloneGeneric = Camera::create([
            'camera_code' => 'CAM-202611-9002',
            'fingerprint' => hash('sha256', 'generic-jogja'),
            'name' => 'Playlist',
            'normalized_name' => 'playlist',
            'category' => 'Publik',
            'region' => 'DIY',
            'source_portal' => 'rtrw.site',
            'stream_type' => 'HLS',
            'stream_url' => 'https://cctvjss.jogjakota.go.id/atcs/ATCS_Simpang_Terban_View_Utara.stream/playlist.m3u8',
            'backup_urls' => [],
            'location' => 'Yogyakarta',
            'status' => 'Online',
        ]);

        $this->artisan('cctv:clean-mirrors')->assertSuccessful();

        $this->assertSame(2, Camera::count());
        $this->assertNull(Camera::find($embedCam->id));

        $winner = $hlsMirror->fresh();
        $this->assertNotNull($winner);
        $this->assertSame('HLS', $winner->stream_type);
        $this->assertSame('501941 JKP SATPOLPP JL MH THAMRIN C02 CCTV 02', $winner->name);
        $this->assertSame(-6.1944, $winner->latitude);

        $this->assertSame('ATCS Simpang Terban View Utara', $standaloneGeneric->fresh()->name);
    }

    public function test_dense_grid_preferences_and_higher_per_page_pagination_work(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->postJson('/preferences', ['default_grid' => '4x4'])
            ->assertOk()
            ->assertJsonPath('preference.default_grid', '4x4');

        $this->actingAs($admin)
            ->postJson('/preferences', ['default_grid' => '5x5'])
            ->assertOk()
            ->assertJsonPath('preference.default_grid', '5x5');

        $this->actingAs($admin)
            ->postJson('/preferences', ['default_grid' => '9x9'])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->getJson('/api/cameras?per_page=25')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 25);
    }

    public function test_cctv_route_command_mode_and_16_per_page_pagination_work(): void
    {
        $this->get('/cctv')->assertRedirect('/login');

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/cctv')
            ->assertOk()
            ->assertSee('Command Center')
            ->assertSee('16 Kamera / Hal');

        $this->actingAs($admin)
            ->get('/cctv?mode=command')
            ->assertOk()
            ->assertSee('COMMAND CENTER')
            ->assertSee('Keluar (Esc)');

        // Default preference is 4x4
        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $admin->id,
            'default_grid' => '4x4',
        ]);

        // Pagination 16 per page preserves active filter
        for ($i = 1; $i <= 18; $i++) {
            Camera::create([
                'camera_code' => sprintf('CAM-202611-%04d', 8000 + $i),
                'fingerprint' => hash('sha256', "test-16-{$i}"),
                'name' => "Kamera Monas {$i}",
                'normalized_name' => "kamera monas {$i}",
                'category' => 'Publik',
                'region' => 'DKI Jakarta',
                'source_portal' => 'jakcctv',
                'stream_type' => 'HLS',
                'stream_url' => "https://example.com/monas-{$i}.m3u8",
                'backup_urls' => [],
                'location' => 'Monas',
                'status' => 'Online',
            ]);
        }

        $this->actingAs($admin)
            ->getJson('/api/cameras?per_page=16&page=1&region=DKI%20Jakarta')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 16)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(16, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras?per_page=16&page=2&region=DKI%20Jakarta')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_admin_can_login_with_username_zey(): void
    {
        config([
            'cctv.admin.email' => 'admin@cctv-command.local',
            'cctv.admin.password' => 'TestAdminPass!99',
            'cctv.operator.name' => 'zey',
            'cctv.operator.email' => 'zey@cctv-command.local',
            'cctv.operator.password' => 'TestOperatorPass!99',
        ]);

        $this->seed(AdminSeeder::class);

        $this->post('/login', [
            'email' => 'zey',
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'zey',
            'password' => 'TestOperatorPass!99',
        ])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_camera_snapshot_export_and_import_are_idempotent(): void
    {
        Camera::create([
            'camera_code' => 'CAM-202611-7777',
            'fingerprint' => hash('sha256', 'snap-test-1'),
            'name' => 'Kamera Snapshot Uji',
            'normalized_name' => 'kamera snapshot uji',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/snap.m3u8',
            'backup_urls' => [],
            'location' => 'Jakarta',
            'status' => 'Online',
        ]);

        $tmpPath = 'storage/framework/testing/test_snapshot.json.gz';
        $this->artisan('cctv:export-snapshot', ['--path' => $tmpPath])->assertSuccessful();

        Camera::query()->delete();
        $this->assertSame(0, Camera::count());

        $this->artisan('cctv:import-snapshot', ['--path' => $tmpPath])->assertSuccessful();
        $this->assertSame(1, Camera::count());
        $this->assertSame('Kamera Snapshot Uji', Camera::first()->name);

        @unlink(base_path($tmpPath));
    }

    public function test_bundaran_hi_quick_sector_only_matches_jakarta_cameras(): void
    {
        $admin = User::factory()->create();

        Camera::create([
            'camera_code' => 'CAM-202611-7788',
            'fingerprint' => hash('sha256', 'thamrin-1'),
            'name' => 'JKP SATPOLPP JL MH THAMRIN C02',
            'normalized_name' => 'jkp satpolpp jl mh thamrin c02',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/thamrin.m3u8',
            'backup_urls' => [],
            'location' => 'Jl. MH Thamrin',
            'status' => 'Online',
        ]);

        Camera::create([
            'camera_code' => 'CAM-202611-7790',
            'fingerprint' => hash('sha256', 'thamrin-medan'),
            'name' => 'MH THAMRIN MEDAN',
            'normalized_name' => 'mh thamrin medan',
            'category' => 'Publik',
            'region' => 'Kota Medan',
            'source_portal' => 'manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/medan.m3u8',
            'backup_urls' => [],
            'location' => 'Jl. MH Thamrin, Medan',
            'status' => 'Online',
        ]);

        Camera::create([
            'camera_code' => 'CAM-202611-7789',
            'fingerprint' => hash('sha256', 'bandung-1'),
            'name' => 'CCTV Braga 01',
            'normalized_name' => 'cctv braga 01',
            'category' => 'Publik',
            'region' => 'Kota Bandung',
            'source_portal' => 'pelindung.bandung',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/braga.m3u8',
            'backup_urls' => [],
            'location' => 'Kota Bandung',
            'status' => 'Online',
        ]);

        foreach (['Sekitar Bundaran HI', 'Thamrin'] as $category) {
            $this->actingAs($admin)
                ->getJson('/api/cameras?category='.urlencode($category))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.camera_code', 'CAM-202611-7788');
        }
    }

    public function test_dpr_mpr_sector_shows_jakarta_cameras_before_other_regions(): void
    {
        $admin = User::factory()->create();

        $jakartaSector = Camera::create([
            'camera_code' => 'CAM-DPR-001',
            'fingerprint' => hash('sha256', 'dpr-jakarta-sector'),
            'name' => 'DPR MPR Senayan',
            'normalized_name' => 'dpr mpr senayan',
            'category' => 'Publik',
            'region' => 'Sekitar DPR MPR',
            'source_portal' => 'manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/dpr-jakarta.m3u8',
            'backup_urls' => [],
            'location' => 'Senayan, Jakarta Pusat',
            'status' => 'Online',
        ]);

        $jakartaRegion = Camera::create([
            'camera_code' => 'CAM-DPR-002',
            'fingerprint' => hash('sha256', 'dpr-dki'),
            'name' => 'DPRD DKI Jakarta',
            'normalized_name' => 'dprd dki jakarta',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/dpr-dki.m3u8',
            'backup_urls' => [],
            'location' => 'Jl. Kebon Sirih, Jakarta Pusat',
            'status' => 'Online',
        ]);

        $bandung = Camera::create([
            'camera_code' => 'CAM-DPR-003',
            'fingerprint' => hash('sha256', 'dpr-bandung'),
            'name' => 'DPRD Kota Bandung',
            'normalized_name' => 'dprd kota bandung',
            'category' => 'Publik',
            'region' => 'Kota Bandung',
            'source_portal' => 'manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/dpr-bandung.m3u8',
            'backup_urls' => [],
            'location' => 'Jl. Sukabumi, Bandung',
            'status' => 'Online',
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/cameras?category='.urlencode('Sekitar DPR MPR'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.camera_code', $bandung->camera_code)
            ->assertJsonPath('data.2.region', 'Kota Bandung');

        $topTwo = array_slice(array_column($response->json('data'), 'camera_code'), 0, 2);
        $this->assertEqualsCanonicalizing(
            [$jakartaSector->camera_code, $jakartaRegion->camera_code],
            $topTwo
        );
    }

    public function test_dashboard_renders_broadcast_director_deck_by_default(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/cctv')
            ->assertOk()
            ->assertSee('DIRECTOR DECK')
            ->assertSee('ON AIR')
            ->assertSee('FILMSTRIP KAMERA');
    }

    public function test_camera_snapshot_import_resolves_camera_code_collision_gracefully(): void
    {
        Camera::create([
            'camera_code' => 'CAM-202611-001',
            'fingerprint' => hash('sha256', 'snapshot-cam-office'),
            'name' => 'Kamera Kantor Monas',
            'normalized_name' => 'kamera kantor monas',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/office-monas.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Online',
        ]);

        $tmpPath = 'storage/framework/testing/collision_snapshot.json.gz';
        $this->artisan('cctv:export-snapshot', ['--path' => $tmpPath])->assertSuccessful();

        // Simulate laptop having a DIFFERENT camera occupying CAM-202611-001
        Camera::query()->delete();
        Camera::create([
            'camera_code' => 'CAM-202611-001',
            'fingerprint' => hash('sha256', 'laptop-local-cam'),
            'name' => 'Kamera Lokal Laptop',
            'normalized_name' => 'kamera lokal laptop',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'rtrw.site',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/laptop.m3u8',
            'backup_urls' => [],
            'location' => 'Jakarta',
            'status' => 'Online',
        ]);

        $this->artisan('cctv:import-snapshot', ['--path' => $tmpPath])->assertSuccessful();
        $this->assertSame(2, Camera::count());

        @unlink(base_path($tmpPath));
    }

    public function test_incidents_csv_export_and_custom_presets_persistence(): void
    {
        $admin = User::factory()->create(['name' => 'zey']);
        $cam = Camera::create([
            'camera_code' => 'CAM-202612-001',
            'fingerprint' => hash('sha256', 'csv-cam-1'),
            'name' => 'Monas Barat 006',
            'normalized_name' => 'monas barat 006',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/monas6.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Online',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/cameras/{$cam->id}/incidents", [
                'severity' => 'critical',
                'note' => '=Laporan kepadatan arus kendaraan',
            ])
            ->assertCreated();

        $csvResponse = $this->actingAs($admin)->get('/api/incidents/export');
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('CAM-202612-001', $csvContent);
        $this->assertStringContainsString("'=Laporan kepadatan arus kendaraan", $csvContent);

        $presets = [
            ['name' => 'Pantauan VIP Monas', 'category' => 'Sekitar Monas', 'region' => 'ALL', 'q' => ''],
        ];

        $this->actingAs($admin)
            ->postJson('/preferences', ['custom_presets' => $presets])
            ->assertOk()
            ->assertJsonPath('preference.custom_presets.0.name', 'Pantauan VIP Monas');
    }

    public function test_sekitar_dpr_mpr_quick_sector_filter_works(): void
    {
        $admin = User::factory()->create();

        Camera::create([
            'camera_code' => 'DPR-TEST-01',
            'fingerprint' => hash('sha256', 'dpr-mpr-1'),
            'name' => 'Gelora 034',
            'normalized_name' => 'gelora 034',
            'category' => 'Publik',
            'region' => 'Sekitar DPR MPR',
            'source_portal' => 'CCTV Nusantara (Balitower)',
            'stream_type' => 'HLS',
            'stream_url' => 'https://cctvnusantara.com/api/stream?id=balitower-m-1974',
            'backup_urls' => [],
            'location' => 'Gelora 034, Sekitar DPR MPR',
            'status' => 'Online',
        ]);

        Camera::create([
            'camera_code' => 'NON-DPR-01',
            'fingerprint' => hash('sha256', 'non-dpr-1'),
            'name' => 'CCTV Braga 02',
            'normalized_name' => 'cctv braga 02',
            'category' => 'Publik',
            'region' => 'Kota Bandung',
            'source_portal' => 'pelindung_bandung',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/braga2.m3u8',
            'backup_urls' => [],
            'location' => 'Braga Bandung',
            'status' => 'Online',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/cameras?category='.urlencode('Sekitar DPR MPR'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.camera_code', 'DPR-TEST-01');
    }

    public function test_viewer_role_cannot_mutate_cameras_or_manage_users_while_admin_can(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer', 'name' => 'viewer1']);

        $cam = Camera::create([
            'camera_code' => 'CAM-RBAC-01',
            'fingerprint' => hash('sha256', 'rbac-1'),
            'name' => 'Monas RBAC Cam',
            'normalized_name' => 'monas rbac cam',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/rbac.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Online',
        ]);

        // Viewer can view dashboard & camera feed APIs
        $this->actingAs($viewer)->get('/')->assertOk()->assertSee('TV Wall 24H');
        $this->actingAs($viewer)->getJson('/api/cameras')->assertOk();
        $this->actingAs($viewer)->getJson('/api/incidents/recent')->assertOk();

        // Viewer is blocked (403) from mutations & user management
        $this->actingAs($viewer)->postJson('/api/cameras', [
            'name' => 'Hack Cam',
            'category' => 'Publik',
            'stream_url' => 'https://example.com/hack.m3u8',
            'location' => 'Jakarta',
        ])->assertForbidden();
        $this->actingAs($viewer)->deleteJson("/api/cameras/{$cam->id}")->assertForbidden();
        $this->actingAs($viewer)->getJson('/api/users')->assertForbidden();

        // Admin can manage user accounts
        $created = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'pantau_malam',
            'password' => 'malam123',
            'role' => 'viewer',
        ])->assertCreated()->json('user');

        $this->actingAs($admin)->getJson('/api/users')->assertOk();
        $this->actingAs($admin)->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
        $this->actingAs($admin)->deleteJson("/api/users/{$created['id']}")->assertOk();
    }

    public function test_recent_incidents_and_priority_health_check_command_work(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $cam = Camera::create([
            'camera_code' => 'MONAS-PRIO-01',
            'fingerprint' => hash('sha256', 'prio-1'),
            'name' => 'Gambir Priority Cam',
            'normalized_name' => 'gambir priority cam',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'Embed',
            'stream_url' => 'embed://custom',
            'backup_urls' => [],
            'location' => 'Gambir Monas',
            'status' => 'Online',
        ]);

        $this->actingAs($admin)->postJson("/api/cameras/{$cam->id}/incidents", [
            'severity' => 'warning',
            'note' => 'Arus kendaraan padat merayap di Gambir',
        ])->assertCreated();

        $this->actingAs($admin)
            ->getJson('/api/incidents/recent')
            ->assertOk()
            ->assertJsonPath('incidents.0.camera_code', 'MONAS-PRIO-01')
            ->assertJsonPath('incidents.0.severity', 'warning');

        $this->artisan('cctv:check-health', ['--priority' => true])->assertSuccessful();
    }

    public function test_offline_cameras_are_sorted_to_the_bottom(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        Camera::create([
            'camera_code' => 'CAM-OFF-99',
            'fingerprint' => hash('sha256', 'sort-off'),
            'name' => 'Kamera Mati Terpin',
            'normalized_name' => 'kamera mati terpin',
            'category' => 'Publik',
            'region' => 'Sekitar DPR MPR',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/off.m3u8',
            'backup_urls' => [],
            'location' => 'Senayan',
            'is_pinned' => true,
            'status' => 'Offline',
        ]);

        Camera::create([
            'camera_code' => 'CAM-ON-01',
            'fingerprint' => hash('sha256', 'sort-on'),
            'name' => 'Kamera Aktif Normal',
            'normalized_name' => 'kamera aktif normal',
            'category' => 'Publik',
            'region' => 'Sekitar DPR MPR',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/on.m3u8',
            'backup_urls' => [],
            'location' => 'Senayan',
            'is_pinned' => false,
            'status' => 'Online',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/cameras')
            ->assertOk()
            ->assertJsonPath('data.0.camera_code', 'CAM-ON-01')
            ->assertJsonPath('data.1.camera_code', 'CAM-OFF-99');
    }

    public function test_created_viewer_account_can_login_and_admin_can_reset_password_and_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'pantau_ruang1',
            'password' => 'pantau2026',
            'role' => 'viewer',
        ])->assertCreated()->json('user');

        $this->assertSame('pantau_ruang1', $created['name']);
        $this->assertSame('viewer', $created['role']);

        // Duplicate username is rejected cleanly
        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'PANTAU_RUANG1',
            'password' => 'lain1234',
            'role' => 'viewer',
        ])->assertStatus(422);

        // Log out admin and test real AJAX login with newly created viewer account
        $this->actingAs($admin)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->postJson('/login', [
            'email' => 'pantau_ruang1',
            'password' => 'pantau2026',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertAuthenticated();
        $this->assertSame('viewer', auth()->user()->role);
        $this->get('/cctv')->assertOk()->assertSee('MODE VIEWER');

        // Log out viewer and let admin reset viewer password
        $this->post('/logout')->assertRedirect('/login');

        $this->actingAs($admin)->putJson("/api/users/{$created['id']}", [
            'name' => 'pantau_ruang1',
            'password' => 'baru9999',
            'role' => 'viewer',
        ])->assertOk();

        // Admin cannot demote their own currently logged-in account
        $this->actingAs($admin)->putJson("/api/users/{$admin->id}", [
            'role' => 'viewer',
        ])->assertStatus(422);

        $this->actingAs($admin)->post('/logout');

        // Old password fails, new password succeeds
        $this->postJson('/login', [
            'email' => 'pantau_ruang1',
            'password' => 'pantau2026',
        ])->assertStatus(422);

        $this->postJson('/login', [
            'email' => 'pantau_ruang1',
            'password' => 'baru9999',
        ])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_selected_cameras_for_command_center_persist_and_filter_in_exact_order(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'name' => 'viewer_cmd']);

        $c1 = Camera::create([
            'camera_code' => 'CAM-SEL-01',
            'fingerprint' => hash('sha256', 'sel-1'),
            'name' => 'Monas Utara',
            'normalized_name' => 'monas utara',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/sel1.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Online',
        ]);

        $c2 = Camera::create([
            'camera_code' => 'CAM-SEL-02',
            'fingerprint' => hash('sha256', 'sel-2'),
            'name' => 'Thamrin Selatan',
            'normalized_name' => 'thamrin selatan',
            'category' => 'Publik',
            'region' => 'Thamrin',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/sel2.m3u8',
            'backup_urls' => [],
            'location' => 'Thamrin',
            'status' => 'Online',
        ]);

        $c3 = Camera::create([
            'camera_code' => 'CAM-SEL-03',
            'fingerprint' => hash('sha256', 'sel-3'),
            'name' => 'Braga Bandung',
            'normalized_name' => 'braga bandung',
            'category' => 'Publik',
            'region' => 'Kota Bandung',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/sel3.m3u8',
            'backup_urls' => [],
            'location' => 'Bandung',
            'status' => 'Online',
        ]);

        // Viewer saves custom cross-region selection order (c3 first, then c1)
        $this->actingAs($viewer)
            ->postJson('/preferences', [
                'selected_camera_ids' => [$c3->id, $c1->id, 999999],
            ])
            ->assertOk()
            ->assertJsonPath('preference.selected_camera_ids', [$c3->id, $c1->id]);

        // API returns exact selected cameras preserving operator order
        $this->actingAs($viewer)
            ->getJson("/api/cameras?ids={$c3->id},{$c1->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.camera_code', 'CAM-SEL-03')
            ->assertJsonPath('data.1.camera_code', 'CAM-SEL-01');

        // Dashboard renders quick-select mode for viewer
        $this->actingAs($viewer)
            ->get('/cctv')
            ->assertOk()
            ->assertSee('PILIH CCTV')
            ->assertSee('Aksi Cepat Pilih Kamera CCTV');
    }

    public function test_unlimited_cctv_pilihan_bulk_select_pagination_and_map_points(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'name' => 'viewer_unlimited']);

        // Create 20 online Monas cameras + 1 offline Monas camera + 2 Bandung cameras (with GPS)
        for ($i = 1; $i <= 20; $i++) {
            Camera::create([
                'camera_code' => sprintf('CAM-UNLIM-%03d', $i),
                'fingerprint' => hash('sha256', "unlim-monas-{$i}"),
                'name' => "Monas Titik {$i}",
                'normalized_name' => "monas titik {$i}",
                'category' => 'Publik',
                'region' => 'Sekitar Monas',
                'source_portal' => 'Manual',
                'stream_type' => 'HLS',
                'stream_url' => "https://example.com/unlim-{$i}.m3u8",
                'backup_urls' => [],
                'latitude' => -6.175 + ($i * 0.0001),
                'longitude' => 106.827 + ($i * 0.0001),
                'location' => 'Monas',
                'status' => 'Online',
            ]);
        }

        Camera::create([
            'camera_code' => 'CAM-UNLIM-OFF',
            'fingerprint' => hash('sha256', 'unlim-monas-off'),
            'name' => 'Monas Offline',
            'normalized_name' => 'monas offline',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/unlim-off.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Offline',
        ]);

        Camera::create([
            'camera_code' => 'CAM-UNLIM-BDG',
            'fingerprint' => hash('sha256', 'unlim-bdg-1'),
            'name' => 'Braga Unlimited 1',
            'normalized_name' => 'braga unlimited 1',
            'category' => 'Publik',
            'region' => 'Kota Bandung',
            'source_portal' => 'Manual',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/unlim-bdg.m3u8',
            'backup_urls' => [],
            'latitude' => -6.9175,
            'longitude' => 107.6191,
            'location' => 'Bandung',
            'status' => 'Online',
        ]);

        // Bulk-select all online Monas cameras (20 cameras — exceeds old 16 cap!)
        $this->actingAs($viewer)
            ->postJson('/api/cameras/select-filtered', [
                'category' => 'Sekitar Monas',
                'only_online' => true,
            ])
            ->assertOk()
            ->assertJsonPath('added', 20)
            ->assertJsonPath('total_selected', 20);

        // Append Bandung online camera as well -> 21 total selected
        $this->actingAs($viewer)
            ->postJson('/api/cameras/select-filtered', [
                'region' => 'Kota Bandung',
                'only_online' => true,
            ])
            ->assertOk()
            ->assertJsonPath('added', 1)
            ->assertJsonPath('total_selected', 21);

        // Category 'Pilihan' paginates cleanly across 2 pages (16 + 5)
        $this->actingAs($viewer)
            ->getJson('/api/cameras?category=Pilihan&per_page=16&page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(16, 'data');

        $this->actingAs($viewer)
            ->getJson('/api/cameras?category=Pilihan&per_page=16&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        // Radar map plots all 21 selected GPS cameras
        $this->actingAs($viewer)
            ->getJson('/api/cameras/map-points?category=Pilihan')
            ->assertOk()
            ->assertJsonCount(21, 'points');
    }

    public function test_auto_repair_normalizes_youtube_promotes_alive_backup_and_enforces_admin_rbac(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer']);

        // Unit assertions on YouTube embed normalization
        $this->assertSame(
            'https://www.youtube.com/embed/8X7gHBhD1Tw?autoplay=1&mute=1&playsinline=1&rel=0',
            Camera::normalizeEmbedUrl('https://www.youtube.com/watch?v=8X7gHBhD1Tw')
        );
        $this->assertSame(
            'https://www.youtube.com/embed/0MPcOeZnXU4?autoplay=1&mute=1&playsinline=1&rel=0',
            Camera::normalizeEmbedUrl('https://youtu.be/0MPcOeZnXU4')
        );
        $this->assertSame(
            'https://stream.example.com/live/cam1.m3u8',
            Camera::normalizeEmbedUrl('https://stream.example.com/live/cam1.m3u8')
        );

        $ytCam = Camera::create([
            'camera_code' => 'CAM-YT-FIX-01',
            'fingerprint' => hash('sha256', 'yt-watch-fix'),
            'name' => 'Merapi Watch Link',
            'normalized_name' => 'merapi watch link',
            'category' => 'Publik',
            'region' => 'Sleman',
            'source_portal' => 'cctvnusantara',
            'stream_type' => 'Embed',
            'stream_url' => 'https://www.youtube.com/watch?v=8X7gHBhD1Tw',
            'backup_urls' => [],
            'location' => 'Sleman',
            'status' => 'Online',
        ]);

        $offlineCam = Camera::create([
            'camera_code' => 'CAM-FIX-BACKUP-01',
            'fingerprint' => hash('sha256', 'fix-backup-1'),
            'name' => 'Simpang Offline Backup',
            'normalized_name' => 'simpang offline backup',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_type' => 'HLS',
            'stream_url' => 'https://dead.example.com/cam.m3u8',
            'backup_urls' => [
                [
                    'source_portal' => 'rtrw.site',
                    'stream_type' => 'HLS',
                    'stream_url' => 'https://alive-backup.example.com/cam.m3u8',
                ],
            ],
            'location' => 'Jakarta',
            'status' => 'Offline',
        ]);

        Http::fake([
            'dead.example.com/*' => Http::response('Not Found', 404),
            'alive-backup.example.com/*' => Http::response('#EXTM3U', 200),
        ]);

        // Viewer is blocked from running repair endpoint
        $this->actingAs($viewer)
            ->postJson('/api/cameras/repair-offline')
            ->assertForbidden();

        // Admin triggers repair -> YouTube URL normalized + Offline camera promoted to alive backup
        $this->actingAs($admin)
            ->postJson('/api/cameras/repair-offline', ['limit' => 20])
            ->assertOk()
            ->assertJsonPath('summary.fixed_youtube', 1)
            ->assertJsonPath('summary.recovered', 1)
            ->assertJsonPath('summary.promoted_backups', 1);

        $this->assertSame(
            'https://www.youtube.com/embed/8X7gHBhD1Tw?autoplay=1&mute=1&playsinline=1&rel=0',
            $ytCam->fresh()->stream_url
        );

        $fixed = $offlineCam->fresh();
        $this->assertSame('Online', $fixed->status);
        $this->assertSame('https://alive-backup.example.com/cam.m3u8', $fixed->stream_url);
        $this->assertSame('rtrw.site', $fixed->source_portal);
        $this->assertSame('https://dead.example.com/cam.m3u8', $fixed->backup_urls[0]['stream_url']);

        // Artisan command --all-youtube succeeds cleanly
        $this->artisan('cctv:repair-offline', ['--all-youtube' => true])->assertSuccessful();
    }

    public function test_youtube_oembed_detection_and_live_first_camera_sorting(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Preserve channel live_stream embed URLs untouched
        $channelUrl = 'https://www.youtube-nocookie.com/embed/live_stream?channel=UCE4GB42V5snV_ptZ_hP4c3A&autoplay=1&mute=1';
        $this->assertSame($channelUrl, Camera::normalizeEmbedUrl($channelUrl));
        $this->assertNull(Camera::extractYouTubeVideoId($channelUrl));

        // 1. Disabled YouTube embed (highest ID — would previously appear first!)
        $ytDisabled = Camera::create([
            'camera_code' => 'CAM-SORT-YT-OFF',
            'fingerprint' => hash('sha256', 'sort-yt-off'),
            'name' => 'YouTube Disabled Owner',
            'normalized_name' => 'youtube disabled owner',
            'category' => 'Publik',
            'region' => 'Kudus',
            'source_portal' => 'cctvnusantara',
            'stream_type' => 'Embed',
            'stream_url' => 'https://www.youtube.com/embed/sSBny-F9N-o',
            'backup_urls' => [],
            'location' => 'Kudus',
            'status' => 'Online',
        ]);

        // 2. Embeddable YouTube (Online, checked)
        $ytOk = Camera::create([
            'camera_code' => 'CAM-SORT-YT-ON',
            'fingerprint' => hash('sha256', 'sort-yt-on'),
            'name' => 'YouTube Embeddable Live',
            'normalized_name' => 'youtube embeddable live',
            'category' => 'Publik',
            'region' => 'Sleman',
            'source_portal' => 'cctvnusantara',
            'stream_type' => 'Embed',
            'stream_url' => 'https://www.youtube.com/embed/8X7gHBhD1Tw',
            'backup_urls' => [],
            'location' => 'Sleman',
            'status' => 'Online',
        ]);

        // 3. Verified Live HLS camera (lower ID, should jump to #1!)
        $hlsLive = Camera::create([
            'camera_code' => 'CAM-SORT-HLS-LIVE',
            'fingerprint' => hash('sha256', 'sort-hls-live'),
            'name' => 'Monas Verified HLS Live',
            'normalized_name' => 'monas verified hls live',
            'category' => 'Publik',
            'region' => 'Sekitar Monas',
            'source_portal' => 'jakcctv',
            'stream_type' => 'HLS',
            'stream_url' => 'https://live-hls.example.com/monas.m3u8',
            'backup_urls' => [],
            'location' => 'Monas',
            'status' => 'Online',
        ]);

        Http::fake([
            'www.youtube.com/oembed*sSBny-F9N-o*' => Http::sequence()
                ->push('Unauthorized', 401)
                ->push(['title' => 'Now Enabled'], 200),
            'www.youtube.com/oembed*8X7gHBhD1Tw*' => Http::response(['title' => 'Merapi Live'], 200),
            'live-hls.example.com/*' => Http::response('#EXTM3U', 200),
        ]);

        // Run health check -> disabled YouTube becomes Offline, live HLS & good YouTube stay Online
        $this->actingAs($admin)
            ->postJson('/api/cameras/health-check')
            ->assertOk()
            ->assertJsonPath('result.online', 2)
            ->assertJsonPath('result.offline', 1);

        $this->assertSame('Offline', $ytDisabled->fresh()->status);
        $this->assertSame('Online', $ytOk->fresh()->status);
        $this->assertSame('Online', $hlsLive->fresh()->status);

        // Live HLS comes first, embeddable YouTube second, disabled Offline YouTube LAST
        $this->actingAs($admin)
            ->getJson('/api/cameras')
            ->assertOk()
            ->assertJsonPath('data.0.camera_code', 'CAM-SORT-HLS-LIVE')
            ->assertJsonPath('data.1.camera_code', 'CAM-SORT-YT-ON')
            ->assertJsonPath('data.2.camera_code', 'CAM-SORT-YT-OFF');

        // When previously offline camera recovers to Online (2nd stub returns 200), it moves back up into the live section
        $this->actingAs($admin)
            ->postJson('/api/cameras/repair-offline', ['camera_id' => $ytDisabled->id])
            ->assertOk()
            ->assertJsonPath('camera.status', 'Online');
    }
}
