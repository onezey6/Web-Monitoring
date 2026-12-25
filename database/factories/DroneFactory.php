<?php

namespace Database\Factories;

use App\Models\Drone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Drone>
 */
class DroneFactory extends Factory
{
    protected $model = Drone::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'DRN-'.str_pad((string) fake()->unique()->numberBetween(1, 999), 3, '0', STR_PAD_LEFT);

        return [
            'drone_code' => $code,
            'name' => 'Unit '.fake()->words(2, true),
            'drone_model' => 'DJI Mavic 2 Enterprise',
            'pilot_name' => fake()->name(),
            'sector_mission' => 'Patroli Sektor Monas',
            'stream_mode' => 'RTMP_INGEST',
            'stream_key' => Drone::generateStreamKey($code),
            'custom_stream_url' => null,
            'use_proxy' => true,
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
            'status' => 'Standby',
            'notes' => 'Siap operasional via DJI Pilot RTMP.',
            'last_live_at' => null,
        ];
    }
}
