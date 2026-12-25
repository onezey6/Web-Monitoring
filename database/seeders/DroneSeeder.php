<?php

namespace Database\Seeders;

use App\Models\Drone;
use Illuminate\Database\Seeder;

class DroneSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            [
                'drone_code' => 'DRN-001',
                'name' => 'Drone 01 · Mavic 2 Enterprise (Alpha)',
                'drone_model' => 'DJI Mavic 2 Enterprise',
                'pilot_name' => 'Tim Udara Ops 01',
                'sector_mission' => 'Patroli Sekitar Monas & Ring 1',
                'stream_mode' => 'RTMP_INGEST',
                'stream_key' => 'drone01-alpha',
                'custom_stream_url' => null,
                'use_proxy' => true,
                'latitude' => -6.1753924,
                'longitude' => 106.8271528,
                'status' => 'Standby',
                'notes' => 'DJI Pilot -> Live Broadcast -> RTMP -> tempel URL RTMP unit DRN-001.',
            ],
            [
                'drone_code' => 'DRN-002',
                'name' => 'Drone 02 · Mavic 2 Enterprise (Bravo)',
                'drone_model' => 'DJI Mavic 2 Enterprise',
                'pilot_name' => 'Tim Udara Ops 02',
                'sector_mission' => 'Pengamanan Sekitar DPR / MPR',
                'stream_mode' => 'RTMP_INGEST',
                'stream_key' => 'drone02-bravo',
                'custom_stream_url' => null,
                'use_proxy' => true,
                'latitude' => -6.2096000,
                'longitude' => 106.8001000,
                'status' => 'Standby',
                'notes' => 'Link RTMP khusus remote Drone 02 (terpisah dari Drone 01).',
            ],
            [
                'drone_code' => 'DRN-003',
                'name' => 'Drone 03 · Tim Charlie (Multi-Model)',
                'drone_model' => 'DJI Mavic 3 Enterprise',
                'pilot_name' => 'Tim Udara Ops 03',
                'sector_mission' => 'Pemantauan Bundaran HI & Thamrin',
                'stream_mode' => 'RTMP_INGEST',
                'stream_key' => 'drone03-charlie',
                'custom_stream_url' => null,
                'use_proxy' => true,
                'latitude' => -6.1950000,
                'longitude' => 106.8230000,
                'status' => 'Standby',
                'notes' => 'Link RTMP khusus remote Drone 03 (DJI Pilot 2 / DJI Fly / Autel).',
            ],
            [
                'drone_code' => 'DRN-004',
                'name' => 'Drone 04 · Tim Delta (Cadangan)',
                'drone_model' => 'DJI Mavic 2 Enterprise',
                'pilot_name' => 'Tim Udara Ops 04',
                'sector_mission' => 'Patroli Mobile / Cadangan',
                'stream_mode' => 'RTMP_INGEST',
                'stream_key' => 'drone04-delta',
                'custom_stream_url' => null,
                'use_proxy' => true,
                'latitude' => -6.1812000,
                'longitude' => 106.8289000,
                'status' => 'Standby',
                'notes' => 'Link RTMP khusus remote Drone 04.',
            ],
        ];

        foreach ($units as $unit) {
            Drone::query()->firstOrCreate(
                ['drone_code' => $unit['drone_code']],
                $unit
            );
        }
    }
}
