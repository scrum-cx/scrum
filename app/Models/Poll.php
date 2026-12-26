<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poll extends Model
{
    use HasFactory;

    protected $fillable = [
        'message_id',
        'question',
        'is_closed',
    ];

    protected function casts(): array
    {
        return [
            'is_closed' => 'boolean',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('position');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(int $teamId, int $viewerId): array
    {
        $votes = $this->relationLoaded('votes') ? $this->votes : $this->votes()->get();
        $options = $this->relationLoaded('options') ? $this->options : $this->options()->get();
        $totalVotes = $votes->count();
        $viewerVote = $votes->firstWhere('user_id', $viewerId);

        return [
            'id' => $this->id,
            'question' => $this->question,
            'is_closed' => $this->is_closed,
            'total_votes' => $totalVotes,
            'user_option_id' => $viewerVote?->poll_option_id,
            'vote_url' => route('teams.polls.vote', [
                'team' => $teamId,
                'poll' => $this->id,
            ]),
            'options' => $options->map(function (PollOption $option) use ($votes, $totalVotes): array {
                $count = $votes->where('poll_option_id', $option->id)->count();
                $percent = $totalVotes > 0 ? (int) round(($count / $totalVotes) * 100) : 0;

                return [
                    'id' => $option->id,
                    'label' => $option->label,
                    'votes' => $count,
                    'percent' => $percent,
                ];
            })->values()->all(),
        ];
    }
}
