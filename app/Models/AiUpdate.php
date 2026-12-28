<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUpdate extends Model
{
    use HasFactory;

    public const SCOPE_INDIVIDUAL = 'individual';

    public const SCOPE_TEAM = 'team';

    public const SOURCE_GEMINI = 'gemini';

    public const SOURCE_FALLBACK = 'fallback';

    protected $fillable = [
        'scope',
        'user_id',
        'team_id',
        'week_start',
        'summary',
        'highlights',
        'suggested_next_steps',
        'risks',
        'source',
        'model',
        'generated_by',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'generated_at' => 'datetime',
            'highlights' => 'array',
            'suggested_next_steps' => 'array',
            'risks' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function isGemini(): bool
    {
        return $this->source === self::SOURCE_GEMINI;
    }

    public function sourceLabel(): string
    {
        return $this->isGemini()
            ? 'Gemini AI' . ($this->model ? " ({$this->model})" : '')
            : 'Smart Fallback';
    }

    public function sourceBadgeClasses(): string
    {
        return $this->isGemini()
            ? 'bg-emerald-100 text-emerald-700'
            : 'bg-slate-200 text-slate-700';
    }
}
