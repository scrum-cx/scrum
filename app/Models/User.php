<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_MANAGER = 'manager';

    public const ROLE_MEMBER = 'member';

    public const PLAN_FREE = 'free';

    public const PLAN_PLUS = 'plus';

    public const FREE_TEAM_LIMIT = 1;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'account_type',
        'avatar_path',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function isManager(): bool
    {
        return $this->account_type === self::ROLE_MANAGER;
    }

    public function isMember(): bool
    {
        return $this->account_type === self::ROLE_MEMBER;
    }

    public function roleLabel(): string
    {
        return $this->isManager() ? 'Manager' : 'Member';
    }

    public function isPlus(): bool
    {
        return $this->plan_tier === self::PLAN_PLUS
            && $this->subscription_status !== 'canceled';
    }

    public function planLabel(): string
    {
        return $this->isPlus() ? 'Plus' : 'Free';
    }

    public function canCreateTeam(?int $ownedCount = null): bool
    {
        if (! $this->isManager()) {
            return false;
        }

        if ($this->isPlus()) {
            return true;
        }

        $count = $ownedCount ?? $this->createdTeams()->count();

        return $count < self::FREE_TEAM_LIMIT;
    }

    public function firstOwnedTeamId(): ?int
    {
        $id = $this->createdTeams()
            ->orderBy('created_at')
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }

        return $initials !== '' ? $initials : 'U';
    }

    public function createdTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'created_by');
    }

    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function joinedTeams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members')
            ->withPivot(['id', 'role', 'joined_at'])
            ->withTimestamps();
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->withTimestamps();
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return route('users.avatar', [
            'user' => $this->id,
            'v' => $this->updated_at?->timestamp ?? 1,
        ]);
    }
}
