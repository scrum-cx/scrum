<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Meeting extends Model
{
    use HasFactory;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_ENDED = 'ended';

    public const STATUSES = [
        self::STATUS_SCHEDULED => 'Scheduled',
        self::STATUS_ONGOING => 'Ongoing',
        self::STATUS_ENDED => 'Ended',
    ];

    protected $fillable = [
        'team_id',
        'project_id',
        'created_by',
        'title',
        'room_name',
        'agenda',
        'scheduled_at',
        'status',
        'started_at',
        'ended_at',
        'notes',
        'notes_updated_at',
        'notes_updated_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'notes_updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Meeting $meeting): void {
            if (empty($meeting->room_name)) {
                $meeting->room_name = static::generateUniqueRoomName((int) $meeting->team_id);
            }
        });
    }

    public static function generateUniqueRoomName(int $teamId): string
    {
        do {
            $room = 'scrum-t' . $teamId . '-' . Str::lower(Str::random(14));
        } while (static::where('room_name', $room)->exists());

        return $room;
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notesUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notes_updated_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(MeetingSignal::class);
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isOngoing(): bool
    {
        return $this->status === self::STATUS_ONGOING;
    }

    public function isEnded(): bool
    {
        return $this->status === self::STATUS_ENDED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function statusBadgeClasses(): string
    {
        return match ($this->status) {
            self::STATUS_ONGOING => 'bg-emerald-100 text-emerald-700',
            self::STATUS_ENDED => 'bg-slate-200 text-slate-600',
            default => 'bg-sky-100 text-sky-700',
        };
    }

    public function start(): void
    {
        $this->status = self::STATUS_ONGOING;
        $this->started_at = $this->started_at ?? now();
        $this->ended_at = null;
        $this->save();
    }

    public function end(): void
    {
        $this->status = self::STATUS_ENDED;
        $this->ended_at = now();
        $this->save();
    }
}
