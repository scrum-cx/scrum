<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'invite_code',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (Team $team): void {
            if (empty($team->invite_code)) {
                $team->invite_code = static::generateUniqueInviteCode();
            }
        });
    }

    public static function generateUniqueInviteCode(): string
    {
        do {
            $code = Str::random(24);
        } while (static::where('invite_code', $code)->exists());

        return $code;
    }

    public static function extractInviteCode(string $input): string
    {
        $trimmed = trim($input);

        if ($trimmed === '') {
            return '';
        }

        if (str_contains($trimmed, '/')) {
            $path = parse_url($trimmed, PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $segments = array_values(array_filter(explode('/', $path)));

                return trim((string) end($segments));
            }
        }

        return $trimmed;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    public function folders(): HasMany
    {
        return $this->hasMany(TeamFolder::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TeamFile::class);
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(WeeklyCheckIn::class);
    }

    public function peerFeedback(): HasMany
    {
        return $this->hasMany(PeerFeedback::class);
    }

    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members')
            ->withPivot(['id', 'role', 'joined_at'])
            ->withTimestamps();
    }

    public function inviteUrl(): string
    {
        return route('invites.show', ['token' => $this->invite_code]);
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id;
    }

    public function isLocked(): bool
    {
        $owner = $this->relationLoaded('creator') ? $this->creator : $this->creator()->first();
        if (! $owner) {
            return false;
        }

        if ($owner->isPlus()) {
            return false;
        }

        $firstTeamId = $owner->firstOwnedTeamId();

        return $firstTeamId !== null && (int) $this->id !== $firstTeamId;
    }

    public function hasMember(User $user): bool
    {
        if ($this->isOwnedBy($user)) {
            return true;
        }

        return $this->memberships()
            ->where('user_id', $user->id)
            ->exists();
    }
}
