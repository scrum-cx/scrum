<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Task extends Model
{
    use HasFactory;

    public const STATUS_TODO = 'todo';

    public const STATUS_DOING = 'doing';

    public const STATUS_DONE = 'done';

    public const STATUSES = [
        self::STATUS_TODO => 'To Do',
        self::STATUS_DOING => 'Doing',
        self::STATUS_DONE => 'Done',
    ];

    public const PRIORITY_LOW = 'low';

    public const PRIORITY_MEDIUM = 'medium';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITIES = [
        self::PRIORITY_LOW => 'Low',
        self::PRIORITY_MEDIUM => 'Medium',
        self::PRIORITY_HIGH => 'High',
    ];

    protected $fillable = [
        'team_id',
        'project_id',
        'title',
        'description',
        'status',
        'priority',
        'assigned_to',
        'created_by',
        'due_date',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function statusBadgeClasses(): string
    {
        return match ($this->status) {
            self::STATUS_DOING => 'bg-amber-100 text-amber-800',
            self::STATUS_DONE => 'bg-emerald-100 text-emerald-700',
            default => 'bg-slate-200 text-slate-700',
        };
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst($this->priority);
    }

    public function priorityBadgeClasses(): string
    {
        return match ($this->priority) {
            self::PRIORITY_HIGH => 'bg-rose-100 text-rose-700',
            self::PRIORITY_LOW => 'bg-slate-100 text-slate-600',
            default => 'bg-sky-100 text-sky-700',
        };
    }

    public function isOverdue(): bool
    {
        return $this->status !== self::STATUS_DONE
            && $this->due_date !== null
            && $this->due_date->lt(Carbon::today());
    }

    public function isDueThisWeek(): bool
    {
        if (! $this->due_date) {
            return false;
        }

        $start = Carbon::now()->startOfWeek()->startOfDay();
        $end = Carbon::now()->endOfWeek()->endOfDay();

        return $this->due_date->betweenIncluded($start, $end);
    }

    public function isDueSoon(): bool
    {
        if ($this->status === self::STATUS_DONE || ! $this->due_date) {
            return false;
        }

        $today = Carbon::today();

        return $this->due_date->gte($today) && $this->due_date->lte($today->copy()->addDays(7));
    }

    public function markStatus(string $status): void
    {
        $this->status = $status;
        $this->completed_at = $status === self::STATUS_DONE
            ? ($this->completed_at ?? now())
            : null;
        $this->save();
    }
}
