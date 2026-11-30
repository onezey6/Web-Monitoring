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
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
