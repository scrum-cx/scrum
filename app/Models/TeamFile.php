<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TeamFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_id',
        'folder_id',
        'name',
        'current_version',
        'uploaded_by',
        'created_by',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(TeamFolder::class, 'folder_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TeamFileVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(TeamFileVersion::class)->latestOfMany('version_number');
    }

    public function canDelete(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id
            || (int) $this->uploaded_by === (int) $user->id
            || ($this->team && $this->team->isOwnedBy($user));
    }
}
