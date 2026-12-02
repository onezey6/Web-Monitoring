<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $fillable = [
        'user_id',
        'active_theme',
        'default_grid',
        'custom_presets',
        'selected_camera_ids',
    ];

    protected function casts(): array
    {
        return [
            'custom_presets' => 'array',
            'selected_camera_ids' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
