<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CameraDeduplicationService;
use App\Services\CctvAdapters\BogorKotaAdapter;
use App\Services\CctvAdapters\GlobalCanada511Adapter;
use App\Services\CctvAdapters\GlobalFinlandDigitrafficAdapter;
use App\Services\CctvAdapters\GlobalHongKongAdapter;
use App\Services\CctvAdapters\GlobalIcelandAdapter;
use App\Services\CctvAdapters\GlobalJapanMlitAdapter;
use App\Services\CctvAdapters\GlobalKoreaSeoulTopisAdapter;
use App\Services\CctvAdapters\GlobalNewZealandAdapter;
use App\Services\CctvAdapters\GlobalSingaporeLtaAdapter;
use App\Services\CctvAdapters\GlobalSpainDgtAdapter;
use App\Services\CctvAdapters\GlobalUkTflAdapter;
use App\Services\CctvAdapters\GlobalUs511Adapter;
use App\Services\CctvAdapters\GlobalUsIowaAdapter;
use App\Services\CctvAdapters\GlobalUsWsdotAdapter;
use App\Services\CctvAdapters\GlobalWorldWebcamsAdapter;
use App\Services\CctvAdapters\MagelangKotaAdapter;
use App\Services\CctvAdapters\SurakartaKotaAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlobalAndIndonesiaCctvAdaptersTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_us_wsdot_adapter_strips_bom_and_converts_web_mercator_coordinates(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://data.wsdot.wa.gov/travelcenter/cameras.json' => Http::response(
                "\xEF\xBB\xBF".json_encode([
                    'features' => [
                        [
                            'attributes' => [
                                'CameraTitle' => 'I-5 at MP 165.5: Seattle Downtown',
                                'ImageURL' => 'https://images.wsdot.wa.gov/nw/005vc16550.jpg',
                                'CompassDirection' => 'N',
                            ],
                            'geometry' => [
                                'x' => -13617900.0,
                                'y' => 6041500.0,
                            ],
                        ],
                        [
                            'attributes' => [
                                'CameraTitle' => 'Invalid Empty URL',
                                'ImageURL' => '',
                            ],
                            'geometry' => ['x' => 0, 'y' => 0],
                        ],
                    ],
                ]),
                200
            ),
        ]);

        $result = app(GlobalUsWsdotAdapter::class)->fetchFeeds();

        $this->assertNull($result['error']);
        $this->assertCount(1, $result['items']);
        $this->assertSame('Amerika Serikat (Washington)', $result['items'][0]['region']);
        $this->assertSame('MJPEG', $result['items'][0]['stream_type']);
        $this->assertSame('Washington, USA (N)', $result['items'][0]['location']);
        $this->assertEqualsWithDelta(47.606, $result['items'][0]['latitude'], 0.05);
        $this->assertEqualsWithDelta(-122.332, $result['items'][0]['longitude'], 0.05);
    }

    public function test_global_hong_kong_and_new_zealand_xml_adapters_parse_feeds_accurately(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://static.data.gov.hk/td/traffic-snapshot-images/code/Traffic_Camera_Locations_En.xml' => Http::response(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<image-list>
  <image>
    <key>H101F</key>
    <region>Hong Kong Island</region>
    <district>Central and Western</district>
    <description>Connaught Road Central</description>
    <latitude>22.2855</latitude>
    <longitude>114.1577</longitude>
    <url>https://tdcctv.data.one.gov.hk/H101F.JPG</url>
  </image>
</image-list>
XML, 200),
            'https://trafficnz.info/service/traffic/rest/4/cameras/all' => Http::response(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<cameras>
  <camera>
    <name>SH1 Harbour Bridge</name>
    <description>Looking South</description>
    <region><name>Auckland</name></region>
    <latitude>-36.8305</latitude>
    <longitude>174.7458</longitude>
    <imageUrl>/camera/10.jpg</imageUrl>
    <offline>false</offline>
    <underMaintenance>false</underMaintenance>
  </camera>
  <camera>
    <name>SH2 Maintenance Cam</name>
    <description>Offline Unit</description>
    <region><name>Wellington</name></region>
    <latitude>-41.2865</latitude>
    <longitude>174.7762</longitude>
    <imageUrl>https://trafficnz.info/camera/20.jpg</imageUrl>
    <offline>true</offline>
    <underMaintenance>false</underMaintenance>
  </camera>
</cameras>
XML, 200),
        ]);

        $hk = app(GlobalHongKongAdapter::class)->fetchFeeds();
        $this->assertNull($hk['error']);
        $this->assertCount(1, $hk['items']);
        $this->assertSame('Hong Kong', $hk['items'][0]['region']);
        $this->assertSame('https://tdcctv.data.one.gov.hk/H101F.JPG', $hk['items'][0]['stream_url']);

        $nz = app(GlobalNewZealandAdapter::class)->fetchFeeds();
        $this->assertNull($nz['error']);
        $this->assertCount(2, $nz['items']);
        $this->assertSame('Selandia Baru', $nz['items'][0]['region']);
        $this->assertSame('https://trafficnz.info/camera/10.jpg', $nz['items'][0]['stream_url']);
        $this->assertSame('Online', $nz['items'][0]['status']);
        $this->assertSame('Offline', $nz['items'][1]['status']);
    }

    public function test_global_uk_tfl_and_singapore_lta_adapters_parse_video_and_image_streams(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.tfl.gov.uk/Place/Type/JamCam' => Http::response([
                [
                    'commonName' => 'Westminster Bridge',
                    'lat' => 51.5007,
                    'lon' => -0.1246,
                    'additionalProperties' => [
                        ['key' => 'available', 'value' => 'true'],
                        ['key' => 'videoUrl', 'value' => 'https://s3-eu-west-1.amazonaws.com/jamcams.tfl.gov.uk/00001.mp4'],
                        ['key' => 'imageUrl', 'value' => 'https://s3-eu-west-1.amazonaws.com/jamcams.tfl.gov.uk/00001.jpg'],
                        ['key' => 'view', 'value' => 'East'],
                    ],
                ],
                [
                    'commonName' => 'Tower Bridge Snapshot',
                    'lat' => 51.5055,
                    'lon' => -0.0754,
                    'additionalProperties' => [
                        ['key' => 'available', 'value' => 'false'],
                        ['key' => 'imageUrl', 'value' => 'https://s3-eu-west-1.amazonaws.com/jamcams.tfl.gov.uk/00002.jpg'],
                    ],
                ],
            ], 200),
            'https://api.data.gov.sg/v1/transport/traffic-images' => Http::response([
                'items' => [
                    [
                        'cameras' => [
                            [
                                'camera_id' => '1701',
                                'image' => 'https://images.data.gov.sg/api/traffic-images/2026/12/1701.jpg',
                                'location' => ['latitude' => 1.3236, 'longitude' => 103.8588],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $uk = app(GlobalUkTflAdapter::class)->fetchFeeds();
        $this->assertNull($uk['error']);
        $this->assertCount(2, $uk['items']);
        $this->assertSame('Inggris (London)', $uk['items'][0]['region']);
        $this->assertSame('MP4', $uk['items'][0]['stream_type']);
        $this->assertSame('Online', $uk['items'][0]['status']);
        $this->assertSame('MJPEG', $uk['items'][1]['stream_type']);
        $this->assertSame('Offline', $uk['items'][1]['status']);

        $sg = app(GlobalSingaporeLtaAdapter::class)->fetchFeeds();
        $this->assertNull($sg['error']);
        $this->assertCount(1, $sg['items']);
        $this->assertSame('Singapura', $sg['items'][0]['region']);
        $this->assertSame('Singapore Expressway Cam 1701', $sg['items'][0]['name']);
    }

    public function test_indonesian_municipal_adapters_parse_bogor_surakarta_and_magelang(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://bsw.kotabogor.go.id/api/cctv' => Http::response([
                'data' => [
                    [
                        'nama_cctv' => 'Simpang Tugu Kujang',
                        'status' => 'Publish',
                        'lokasi' => 'Jl. Pajajaran',
                        'pemilik_cctv' => 'Dishub Kota Bogor',
                        'lat' => '-6.6014',
                        'lng' => '106.8051',
                        'url_gambar' => 'https://restreamer3.kotabogor.go.id/memfs/abc-123.jpg',
                        'embed' => 'https://restreamer3.kotabogor.go.id/abc-123.html',
                    ],
                    [
                        'nama_cctv' => 'Kamera Draft',
                        'status' => 'Unpublish',
                        'url_gambar' => 'https://restreamer3.kotabogor.go.id/memfs/skip-001.jpg',
                    ],
                    [
                        'nama_cctv' => 'Embed Only Bogor',
                        'status' => 'Publish',
                        'embed' => 'https://player.kotabogor.go.id/embed/cam2',
                    ],
                ],
            ], 200),
            'https://ccroom-dishub.surakarta.go.id/api/cctv' => Http::response([
                'data' => [
                    [
                        'nama' => 'Simpang Gladag Solo',
                        'stream_url' => 'https://ccroom-dishub.surakarta.go.id/stream/gladag.mjpg',
                        'latitude' => -7.5715,
                        'longitude' => 110.8286,
                    ],
                ],
            ], 200),
            'https://cctv.magelangkota.go.id/' => Http::response(
                '<div wire:snapshot="{&quot;name&quot;:&quot;Alun-Alun Magelang&quot;,&quot;hls_link&quot;:&quot;https:\/\/stream.magelangkota.go.id\/live\/alun.m3u8&quot;,&quot;name&quot;:&quot;Alun-Alun Magelang&quot;,&quot;hls_link&quot;:&quot;https:\/\/stream.magelangkota.go.id\/live\/alun.m3u8&quot;}"></div>',
                200
            ),
        ]);

        $bogor = app(BogorKotaAdapter::class)->fetchFeeds();
        $this->assertNull($bogor['error']);
        $this->assertCount(2, $bogor['items']);
        $this->assertSame('Kota Bogor', $bogor['items'][0]['region']);
        $this->assertSame('https://restreamer3.kotabogor.go.id/memfs/abc-123.m3u8', $bogor['items'][0]['stream_url']);
        $this->assertSame('HLS', $bogor['items'][0]['stream_type']);
        $this->assertSame('Embed', $bogor['items'][1]['stream_type']);

        $solo = app(SurakartaKotaAdapter::class)->fetchFeeds();
        $this->assertNull($solo['error']);
        $this->assertCount(1, $solo['items']);
        $this->assertSame('Kota Surakarta', $solo['items'][0]['region']);
        $this->assertSame('MJPEG', $solo['items'][0]['stream_type']);

        $magelang = app(MagelangKotaAdapter::class)->fetchFeeds();
        $this->assertNull($magelang['error']);
        $this->assertCount(1, $magelang['items']);
        $this->assertSame('Kota Magelang', $magelang['items'][0]['region']);
        $this->assertSame('https://stream.magelangkota.go.id/live/alun.m3u8', $magelang['items'][0]['stream_url']);
        $this->assertSame('HLS', $magelang['items'][0]['stream_type']);
    }

    public function test_adapter_returns_error_and_empty_items_on_upstream_http_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://data.wsdot.wa.gov/travelcenter/cameras.json' => Http::response('Service Unavailable', 503),
        ]);

        $result = app(GlobalUsWsdotAdapter::class)->fetchFeeds();

        $this->assertSame([], $result['items']);
        $this->assertStringContainsString('503', (string) $result['error']);
    }

    public function test_camera_country_filter_separates_indonesia_and_new_global_regions(): void
    {
        $admin = User::factory()->create();
        $dedup = app(CameraDeduplicationService::class);

        $seeds = [
            ['name' => 'Bogor Tugu Kujang', 'region' => 'Kota Bogor', 'source_portal' => 'bogor.kota', 'stream_url' => 'https://example.com/bogor.m3u8'],
            ['name' => 'Seattle I-5', 'region' => 'Amerika Serikat (Washington)', 'source_portal' => 'us.wsdot', 'stream_url' => 'https://example.com/us.jpg'],
            ['name' => 'Hong Kong Central', 'region' => 'Hong Kong', 'source_portal' => 'hk.td', 'stream_url' => 'https://example.com/hk.jpg'],
            ['name' => 'Auckland SH1', 'region' => 'Selandia Baru', 'source_portal' => 'nz.nzta', 'stream_url' => 'https://example.com/nz.jpg'],
            ['name' => 'London Westminster', 'region' => 'Inggris (London)', 'source_portal' => 'uk.tfl', 'stream_url' => 'https://example.com/uk.mp4'],
        ];

        foreach ($seeds as $seed) {
            $dedup->storeOrMerge(array_merge([
                'category' => 'Publik',
                'location' => $seed['region'],
            ], $seed));
        }

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Indonesia')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region', 'Kota Bogor');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Amerika%20Serikat')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region', 'Amerika Serikat (Washington)');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Hong%20Kong')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region', 'Hong Kong');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Selandia%20Baru')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region', 'Selandia Baru');

        $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertSee('Amerika Serikat (Washington)')
            ->assertSee('Kota Bogor');
    }

    public function test_extended_global_adapters_parse_spain_iceland_finland_canada_us_and_worldcams(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://nap.dgt.es/datex2/v3/dgt/DevicePublication/camaras_datex2_v36.xml' => Http::response(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<d2:payload xmlns:ns2="http://levelC/schema/3/faultAndStatus" xmlns:loc="http://levelC/schema/3/locationReferencing" xmlns:lse="http://levelC/schema/3/locationReferencingSpanishExtension" xmlns:fse="http://levelC/schema/3/faultAndStatusSpanishExtension">
  <ns2:device id="176130">
    <ns2:pointLocation>
      <loc:roadName>A-62</loc:roadName>
      <loc:roadDestination>BURGOS</loc:roadDestination>
      <loc:latitude>42.2624</loc:latitude>
      <loc:longitude>-3.9403</loc:longitude>
      <lse:kilometerPoint>25.3</lse:kilometerPoint>
      <lse:province>BURGOS</lse:province>
    </ns2:pointLocation>
    <fse:deviceUrl>https://etraffic.dgt.es/camarasEtraffic/176130.jpg</fse:deviceUrl>
  </ns2:device>
</d2:payload>
XML, 200),
            'https://gagnaveita.vegagerdin.is/api/vefmyndavelar2014_1' => Http::response([
                [
                    'Myndavel' => 'Hellisheidi',
                    'Vegheiti' => 'Hringvegur',
                    'Skyring' => 'Hellisheidi West',
                    'Slod' => 'https://www.vegagerdin.is/vgdata/vefmyndavelar/hellisheidi_1.jpg',
                    'Breidd' => 64.018296,
                    'Lengd' => -21.342636,
                ],
            ], 200),
            'https://tie.digitraffic.fi/api/weathercam/v1/stations' => Http::response([
                'features' => [
                    [
                        'geometry' => ['coordinates' => [23.99616, 60.05374, 0]],
                        'properties' => [
                            'name' => 'kt51_Inkoo',
                            'collectionStatus' => 'GATHERING',
                            'presets' => [['id' => 'C0150301', 'inCollection' => true]],
                        ],
                    ],
                ],
            ], 200),
            'https://services.arcgis.com/8lRhdTsQyJpO52F1/arcgis/rest/services/Traffic_Cameras_View/FeatureServer/0/query*' => Http::response([
                'features' => [
                    [
                        'attributes' => [
                            'Desc_' => 'I-35 Ames',
                            'VideoURL' => 'https://video.iowadot.gov/hls/ames/amtv05lb/playlist.m3u8',
                            'ImageURL' => 'https://atmsqf.iowadot.gov/SNAPSHOTS/amtv05hd.jpeg',
                            'REGION' => 'Ames',
                            'latitude' => 41.979323,
                            'longitude' => -93.571019,
                        ],
                    ],
                ],
            ], 200),
            'https://511on.ca/map/mapIcons/Cameras' => Http::response([
                'item2' => [['itemId' => '1', 'location' => [43.65, -79.38], 'title' => 'Toronto QEW']],
            ], 200),
            'https://fl511.com/map/mapIcons/Cameras' => Http::response([
                'item2' => [['itemId' => '10', 'location' => [25.76, -80.19], 'title' => 'Miami I-95']],
            ], 200),
            'https://*/map/mapIcons/Cameras' => Http::response(['item2' => []], 200),
            'https://www.youtube.com/*' => Http::response('"isLiveNow":true,"videoId":"ABCdef12345"', 200),
        ]);

        $es = app(GlobalSpainDgtAdapter::class)->fetchFeeds();
        $this->assertNull($es['error']);
        $this->assertCount(1, $es['items']);
        $this->assertSame('Spanyol', $es['items'][0]['region']);
        $this->assertSame('https://etraffic.dgt.es/camarasEtraffic/176130.jpg', $es['items'][0]['stream_url']);

        $is = app(GlobalIcelandAdapter::class)->fetchFeeds();
        $this->assertNull($is['error']);
        $this->assertCount(1, $is['items']);
        $this->assertSame('Islandia', $is['items'][0]['region']);

        $fi = app(GlobalFinlandDigitrafficAdapter::class)->fetchFeeds();
        $this->assertNull($fi['error']);
        $this->assertCount(1, $fi['items']);
        $this->assertSame('https://weathercam.digitraffic.fi/C0150301.jpg', $fi['items'][0]['stream_url']);

        $ia = app(GlobalUsIowaAdapter::class)->fetchFeeds();
        $this->assertNull($ia['error']);
        $this->assertCount(1, $ia['items']);
        $this->assertSame('HLS', $ia['items'][0]['stream_type']);
        $this->assertSame('Amerika Serikat (Iowa)', $ia['items'][0]['region']);

        $ca = app(GlobalCanada511Adapter::class)->fetchFeeds();
        $this->assertNull($ca['error']);
        $this->assertCount(1, $ca['items']);
        $this->assertSame('Kanada', $ca['items'][0]['region']);
        $this->assertSame('https://511on.ca/map/Cctv/1', $ca['items'][0]['stream_url']);

        $us511 = app(GlobalUs511Adapter::class)->fetchFeeds();
        $this->assertNull($us511['error']);
        $this->assertCount(1, $us511['items']);
        $this->assertSame('Amerika Serikat (Florida)', $us511['items'][0]['region']);

        $world = app(GlobalWorldWebcamsAdapter::class)->fetchFeeds();
        $this->assertNull($world['error']);
        $this->assertCount(12, $world['items']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/ABCdef12345?autoplay=1&mute=1', $world['items'][0]['stream_url']);
    }

    public function test_japan_mlit_and_south_korea_seoul_topis_adapters_parse_official_feeds(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://www.river.go.jp/kawabou/file/files/map/pref/prefarea.json' => Http::response([
                'prefs' => [
                    ['prefCd' => 101, 'prefNm' => '北海道', 'altPrefNm' => null],
                    ['prefCd' => 104, 'prefNm' => '北海道', 'altPrefNm' => '北海道道央'],
                    ['prefCd' => 1301, 'prefNm' => '東京都', 'altPrefNm' => null],
                ],
            ], 200),
            'https://www.river.go.jp/kawabou/file/gjson/scam/104.json' => Http::response([
                'features' => [
                    [
                        'geometry' => ['coordinates' => [141.3510, 43.0600]],
                        'properties' => ['id' => 100081001, 'name' => '豊平川KP19.8', 'pause' => 0],
                    ],
                    [
                        'geometry' => ['coordinates' => [141.3520, 43.0610]],
                        'properties' => ['id' => 100081002, 'name' => 'Paused Cam', 'pause' => 1],
                    ],
                ],
            ], 200),
            'https://www.river.go.jp/kawabou/file/gjson/scam/1301.json' => Http::response([
                'features' => [
                    [
                        'geometry' => ['coordinates' => [139.7319, 35.6472]],
                        'properties' => ['id' => 303329013, 'name' => '四ノ橋', 'pause' => 0],
                    ],
                ],
            ], 200),
            'https://topis.seoul.go.kr/map/cctv/selectCctvList.do' => Http::response([
                'rows' => [
                    ['camId' => '920', 'camName' => '개화사거리', 'lat' => 37.5725, 'lng' => 126.80371],
                ],
            ], 200),
            'https://topis.seoul.go.kr/map/selectCctvInfo.do' => Http::response([
                'rows' => [
                    [
                        'cctvId' => '920',
                        'cctvName' => '개화사거리',
                        'roadNm' => '개화동로',
                        'axX' => 126.80371,
                        'axY' => 37.5725,
                        'hlsUrl' => 'https://topiscctv1.eseoul.go.kr/edge12/ch133.stream/playlist.m3u8',
                    ],
                ],
            ], 200),
        ]);

        $jp = app(GlobalJapanMlitAdapter::class)->fetchFeeds();
        $this->assertNull($jp['error']);
        $this->assertCount(2, $jp['items']);
        $this->assertSame('Jepang', $jp['items'][0]['region']);
        $this->assertSame('https://cam.river.go.jp/cam/now/100081001.jpg', $jp['items'][0]['stream_url']);
        $this->assertSame('https://cam.river.go.jp/cam/now/303329013.jpg', $jp['items'][1]['stream_url']);

        $kr = app(GlobalKoreaSeoulTopisAdapter::class)->fetchFeeds();
        $this->assertNull($kr['error']);
        $this->assertCount(1, $kr['items']);
        $this->assertSame('Korea Selatan', $kr['items'][0]['region']);
        $this->assertSame('HLS', $kr['items'][0]['stream_type']);
        $this->assertSame('https://topiscctv1.eseoul.go.kr/edge12/ch133.stream/playlist.m3u8', $kr['items'][0]['stream_url']);
    }

    public function test_country_filter_groups_all_us_states_and_filters_new_global_countries(): void
    {
        $admin = User::factory()->create();
        $dedup = app(CameraDeduplicationService::class);

        $seeds = [
            ['name' => 'Jakarta Monas', 'region' => 'DKI Jakarta', 'source_portal' => 'jakcctv', 'stream_url' => 'https://example.com/jkt.m3u8'],
            ['name' => 'Miami I-95', 'region' => 'Amerika Serikat (Florida)', 'source_portal' => 'us.511', 'stream_url' => 'https://example.com/fl.jpg'],
            ['name' => 'Ames I-35', 'region' => 'Amerika Serikat (Iowa)', 'source_portal' => 'us.iowa', 'stream_url' => 'https://example.com/ia.m3u8'],
            ['name' => 'Madrid A-1', 'region' => 'Spanyol', 'source_portal' => 'es.dgt', 'stream_url' => 'https://example.com/es.jpg'],
            ['name' => 'Toronto QEW', 'region' => 'Kanada', 'source_portal' => 'ca.511', 'stream_url' => 'https://example.com/ca.jpg'],
            ['name' => 'Mekkah Haram', 'region' => 'Arab Saudi', 'source_portal' => 'global.worldcams', 'stream_url' => 'https://www.youtube-nocookie.com/embed/IsJTAdC3-Jw'],
        ];

        foreach ($seeds as $seed) {
            $dedup->storeOrMerge(array_merge([
                'category' => 'Publik',
                'location' => $seed['region'],
            ], $seed));
        }

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Amerika%20Serikat')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Spanyol')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Kanada')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Arab%20Saudi')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson('/api/cameras?country=Indonesia')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region', 'DKI Jakarta');
    }
}
