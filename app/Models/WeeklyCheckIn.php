<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyCheckIn extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_id',
        'user_id',
        'week_start',
        'completed_work',
        'next_steps',
        'blockers',
        'mood_rating',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'mood_rating' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moodLabel(): string
    {
        return match ($this->mood_rating) {
            5 => 'Great (5/5)',
            4 => 'Good (4/5)',
            3 => 'Okay (3/5)',
            2 => 'Stressed (2/5)',
            default => 'Blocked (1/5)',
        };
    }

    public function moodBadgeClasses(): string
    {
        return match ($this->mood_rating) {
            5, 4 => 'bg-emerald-100 text-emerald-700',
            3 => 'bg-amber-100 text-amber-800',
            default => 'bg-rose-100 text-rose-700',
        };
    }
}
