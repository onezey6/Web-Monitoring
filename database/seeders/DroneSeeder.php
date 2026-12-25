<?php

namespace Database\Seeders;

use App\Models\Drone;
use Illuminate\Database\Seeder;

class DroneSeeder extends Seeder
{
    public function run(): void
    {
        Drone::query()->firstOrCreate(
            ['drone_code' => 'DRN-001'],
            [
                'name' => 'Mavic 2 Enterprise #1 (Alpha)',
                'drone_model' => 'DJI Mavic 2 Enterprise',
                'pilot_name' => 'Tim Udara Ops 01',
                'sector_mission' => 'Patroli Sekitar Monas & Ring 1',
                'stream_mode' => 'RTMP_INGEST',
                'stream_key' => 'drn-001-mavic2ent',
                'custom_stream_url' => null,
                'use_proxy' => true,
                'latitude' => -6.1753924,
                'longitude' => 106.8271528,
                'status' => 'Standby',
                'notes' => 'Buka DJI Pilot -> Pengaturan -> Live Broadcast -> RTMP -> tempel URL RTMP unit ini.',
            ]
        );
    }
}
