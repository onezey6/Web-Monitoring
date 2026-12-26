<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DroneLog extends Model
{
    public const TYPES = [
        'flight_session',
        'incident',
    ];

    public const SEVERITIES = [
        'info',
        'warning',
        'critical',
    ];

    protected $fillable = [
        'drone_id',
        'user_id',
        'log_type',
        'severity',
        'pilot_name',
        'sector_mission',
        'note',
        'started_at',
        'ended_at',
        'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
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
