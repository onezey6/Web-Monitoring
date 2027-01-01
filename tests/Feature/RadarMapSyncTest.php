<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RadarMapSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_map_points_excludes_null_and_zero_gps_and_reports_accurate_meta(): void
    {
        $user = User::factory()->create();

        $this->createCamera([
            'camera_code' => 'CAM-202701-001',
            'name' => 'Jakarta Monas',
            'region' => 'DKI Jakarta',
            'latitude' => -6.1754,
            'longitude' => 106.8272,
            'status' => 'Online',
        ]);

        $this->createCamera([
            'camera_code' => 'CAM-202701-002',
            'name' => 'Kamera Tanpa GPS',
            'region' => 'DKI Jakarta',
            'latitude' => null,
            'longitude' => null,
            'status' => 'Online',
        ]);

        $this->createCamera([
            'camera_code' => 'CAM-202701-003',
            'name' => 'Kamera Nol Nol',
            'region' => 'DKI Jakarta',
            'latitude' => 0.0,
            'longitude' => 0.0,
            'status' => 'Online',
        ]);

        $response = $this->actingAs($user)
            ->getJson('/api/cameras/map-points?include_bounds=1')
            ->assertOk();

        $response->assertJsonPath('mode', 'points');
        $response->assertJsonPath('meta.total_matching', 3);
        $response->assertJsonPath('meta.total_with_gps', 1);
        $response->assertJsonPath('meta.total_without_gps', 2);
        $response->assertJsonPath('meta.in_viewport', 1);
        $response->assertJsonPath('meta.returned', 1);
        $response->assertJsonCount(1, 'points');
        $response->assertJsonPath('points.0.camera_code', 'CAM-202701-001');
        $response->assertJsonStructure([
            'bounds' => ['min_lat', 'max_lat', 'min_lng', 'max_lng'],
        ]);
    }

    public function test_map_points_filters_by_viewport_bounding_box_and_active_filters(): void
    {
        $user = User::factory()->create();

        $this->createCamera([
            'camera_code' => 'CAM-202701-011',
            'name' => 'Bundaran HI',
            'region' => 'DKI Jakarta',
            'latitude' => -6.1950,
            'longitude' => 106.8230,
            'status' => 'Online',
        ]);

        $this->createCamera([
            'camera_code' => 'CAM-202701-012',
            'name' => 'Bundaran HI Offline',
            'region' => 'DKI Jakarta',
            'latitude' => -6.1960,
            'longitude' => 106.8240,
            'status' => 'Offline',
        ]);

        $this->createCamera([
            'camera_code' => 'CAM-202701-013',
            'name' => 'Tugu Surabaya',
            'region' => 'Surabaya',
            'latitude' => -7.2458,
            'longitude' => 112.7378,
            'status' => 'Online',
        ]);

        // Viewport only around Jakarta + status Online
        $response = $this->actingAs($user)
            ->getJson('/api/cameras/map-points?south=-6.3&west=106.7&north=-6.1&east=106.9&status=Online')
            ->assertOk();

        $response->assertJsonPath('meta.total_matching', 2);
        $response->assertJsonPath('meta.total_with_gps', 2);
        $response->assertJsonPath('meta.in_viewport', 1);
        $response->assertJsonCount(1, 'points');
        $response->assertJsonPath('points.0.camera_code', 'CAM-202701-011');

        // Region + search query filter
        $this->actingAs($user)
            ->getJson('/api/cameras/map-points?region=Surabaya&q=Tugu')
            ->assertOk()
            ->assertJsonCount(1, 'points')
            ->assertJsonPath('points.0.camera_code', 'CAM-202701-013');
    }

    public function test_map_points_cluster_mode_aggregates_all_matching_cameras(): void
    {
        $user = User::factory()->create();

        // 3 cameras in Jakarta cluster cell, 2 in London cluster cell
        $coords = [
            ['code' => 'CAM-202701-021', 'region' => 'DKI Jakarta', 'lat' => -6.20, 'lng' => 106.82, 'status' => 'Online'],
            ['code' => 'CAM-202701-022', 'region' => 'DKI Jakarta', 'lat' => -6.21, 'lng' => 106.83, 'status' => 'Online'],
            ['code' => 'CAM-202701-023', 'region' => 'DKI Jakarta', 'lat' => -6.19, 'lng' => 106.81, 'status' => 'Offline'],
            ['code' => 'CAM-202701-024', 'region' => 'Inggris (London)', 'lat' => 51.50, 'lng' => -0.12, 'status' => 'Online'],
            ['code' => 'CAM-202701-025', 'region' => 'Inggris (London)', 'lat' => 51.51, 'lng' => -0.11, 'status' => 'Offline'],
        ];

        foreach ($coords as $idx => $item) {
            $this->createCamera([
                'camera_code' => $item['code'],
                'name' => 'Camera '.$idx,
                'region' => $item['region'],
                'latitude' => $item['lat'],
                'longitude' => $item['lng'],
                'status' => $item['status'],
            ]);
        }

        $response = $this->actingAs($user)
            ->getJson('/api/cameras/map-points?cluster=1&zoom=4&cluster_threshold=2')
            ->assertOk();

        $response->assertJsonPath('mode', 'clusters');
        $response->assertJsonPath('meta.total_with_gps', 5);
        $response->assertJsonPath('meta.in_viewport', 5);
        $response->assertJsonCount(0, 'points');

        $clusters = $response->json('clusters');
        $this->assertNotEmpty($clusters);

        $totalCount = array_sum(array_column($clusters, 'count'));
        $totalOnline = array_sum(array_column($clusters, 'online_count'));
        $totalOffline = array_sum(array_column($clusters, 'offline_count'));

        $this->assertSame(5, $totalCount);
        $this->assertSame(3, $totalOnline);
        $this->assertSame(2, $totalOffline);
        $response->assertJsonStructure([
            'clusters' => [
                '*' => ['lat', 'lng', 'count', 'online_count', 'offline_count', 'min_lat', 'max_lat', 'min_lng', 'max_lng', 'sample_region'],
            ],
        ]);
    }

    public function test_map_points_without_cluster_remains_backward_compatible(): void
    {
        $user = User::factory()->create();

        $this->createCamera([
            'camera_code' => 'CAM-202701-031',
            'name' => 'Compat Cam',
            'region' => 'Bandung',
            'latitude' => -6.9175,
            'longitude' => 107.6191,
            'status' => 'Online',
        ]);

        $this->actingAs($user)
            ->getJson('/api/cameras/map-points')
            ->assertOk()
            ->assertJsonStructure([
                'points' => [
                    '*' => [
                        'id',
                        'camera_code',
                        'name',
                        'category',
                        'region',
                        'source_portal',
                        'stream_type',
                        'stream_url',
                        'resolved_stream_url',
                        'proxy_url',
                        'backup_urls',
                        'use_proxy',
                        'latitude',
                        'longitude',
                        'location',
                        'status',
                        'is_pinned',
                    ],
                ],
            ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCamera(array $overrides): Camera
    {
        $code = (string) ($overrides['camera_code'] ?? 'CAM-202701-999');

        return Camera::create(array_merge([
            'camera_code' => $code,
            'fingerprint' => sha1($code),
            'name' => 'Test Camera',
            'normalized_name' => 'test camera',
            'category' => 'Publik',
            'region' => 'DKI Jakarta',
            'source_portal' => 'jakcctv',
            'stream_type' => 'HLS',
            'stream_url' => 'https://example.com/'.strtolower($code).'.m3u8',
            'backup_urls' => [],
            'use_proxy' => false,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'location' => 'Jakarta',
            'status' => 'Online',
            'is_pinned' => false,
        ], $overrides));
    }
}
