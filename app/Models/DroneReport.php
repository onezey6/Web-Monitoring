<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DroneReport extends Model
{
    public const SITUATION_STATUSES = [
        'KONDUSIF',
        'RAMAI_TERKENDALI',
        'SIAGA_PADAT',
        'DARURAT',
    ];

    protected $fillable = [
        'report_number',
        'drone_id',
        'user_id',
        'title',
        'situation_status',
        'pilot_name',
        'sector_mission',
        'latitude',
        'longitude',
        'people_current',
        'people_peak',
        'people_avg',
        'vehicles_current',
        'vehicles_peak',
        'hotspots_peak',
        'crowd_alerts_count',
        'ai_mode',
        'monitoring_duration_seconds',
        'summary_narrative',
        'recommendations',
        'snapshot_paths',
        'observed_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'people_current' => 'integer',
            'people_peak' => 'integer',
            'people_avg' => 'float',
            'vehicles_current' => 'integer',
            'vehicles_peak' => 'integer',
            'hotspots_peak' => 'integer',
            'crowd_alerts_count' => 'integer',
            'monitoring_duration_seconds' => 'integer',
            'snapshot_paths' => 'array',
            'observed_at' => 'datetime',
        ];
    }

    public static function generateReportNumber(string $droneCode): string
    {
        $cleanCode = strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', $droneCode)) ?: 'DRN';
        $stamp = now()->timezone('Asia/Jakarta')->format('Ymd-His');

        return "SITREP-{$cleanCode}-{$stamp}-".strtoupper(Str::random(3));
    }

    public function drone(): BelongsTo
    {
        return $this->belongsTo(Drone::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
