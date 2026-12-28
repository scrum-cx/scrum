<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportRequest extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_SOLVED = 'solved';

    public const CATEGORIES = [
        'general' => 'General Issue',
        'technical' => 'Technical / Bug',
        'access' => 'Access / Permissions',
        'task' => 'Task / Workload',
        'schedule' => 'Deadline / Schedule',
    ];

    protected $fillable = [
        'team_id',
        'user_id',
        'subject',
        'category',
        'description',
        'status',
        'resolved_by',
        'resolved_at',
        'manager_note',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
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

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isSolved(): bool
    {
        return $this->status === self::STATUS_SOLVED;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function statusLabel(): string
    {
        return $this->isSolved() ? 'Solved' : 'Unsolved';
    }

    public function statusBadgeClasses(): string
    {
        return $this->isSolved()
            ? 'bg-emerald-100 text-emerald-700'
            : 'bg-amber-100 text-amber-800';
    }

    public function markSolved(User $manager, ?string $note = null): void
    {
        $this->update([
            'status' => self::STATUS_SOLVED,
            'resolved_by' => $manager->id,
            'resolved_at' => now(),
            'manager_note' => $note !== null && trim($note) !== '' ? trim($note) : $this->manager_note,
        ]);
    }

    public function reopen(): void
    {
        $this->update([
            'status' => self::STATUS_OPEN,
            'resolved_by' => null,
            'resolved_at' => null,
        ]);
    }
}
