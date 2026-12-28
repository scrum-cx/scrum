<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeerFeedback extends Model
{
    use HasFactory;

    protected $table = 'peer_feedback';

    protected $fillable = [
        'team_id',
        'project_id',
        'from_user_id',
        'to_user_id',
        'rating',
        'message',
        'is_manager_feedback',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_manager_feedback' => 'boolean',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function starsText(): string
    {
        $filled = max(0, min(5, $this->rating));

        return str_repeat('★', $filled) . str_repeat('☆', 5 - $filled);
    }

    public function displaySenderName(): string
    {
        if ($this->is_manager_feedback) {
            return $this->sender?->name ?? 'Manager';
        }

        return 'Anonymous Teammate';
    }
}
