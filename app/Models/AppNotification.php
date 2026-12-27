<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppNotification extends Model
{
    use HasFactory;

    public const TYPE_DEADLINE_UPCOMING = 'deadline_upcoming';

    public const TYPE_DEADLINE_OVERDUE = 'deadline_overdue';

    public const TYPE_DEADLINE_COLLISION = 'deadline_collision';

    public const TYPE_TASK_ASSIGNED = 'task_assigned';

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_DANGER = 'danger';

    protected $fillable = [
        'user_id',
        'type',
        'severity',
        'title',
        'message',
        'link_url',
        'dedupe_key',
        'meta',
        'read_at',
        'emailed_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'read_at' => 'datetime',
            'emailed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    public function markRead(): void
    {
        if ($this->read_at === null) {
            $this->update(['read_at' => now()]);
        }
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_DEADLINE_COLLISION => 'Deadline Collision',
            self::TYPE_DEADLINE_OVERDUE => 'Overdue Deadline',
            self::TYPE_DEADLINE_UPCOMING => 'Upcoming Deadline',
            self::TYPE_TASK_ASSIGNED => 'Task Assigned',
            default => 'Notification',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this->severity) {
            self::SEVERITY_DANGER => 'bg-rose-100 text-rose-700',
            self::SEVERITY_WARNING => 'bg-amber-100 text-amber-800',
            default => 'bg-sky-100 text-sky-700',
        };
    }
}
