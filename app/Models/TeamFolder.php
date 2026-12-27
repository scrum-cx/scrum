<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class TeamFolder extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_id',
        'parent_id',
        'name',
        'created_by',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function files(): HasMany
    {
        return $this->hasMany(TeamFile::class, 'folder_id')->latest('updated_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return Collection<int, TeamFolder>
     */
    public function breadcrumbs(): Collection
    {
        $trail = collect();
        $cursor = $this;
        $guard = 0;

        while ($cursor && $guard < 25) {
            $trail->prepend($cursor);
            $cursor = $cursor->parent;
            $guard++;
        }

        return $trail;
    }

    /**
     * Collect all storage paths for files within this folder and its subfolders.
     *
     * @return array<int, string>
     */
    public function allDescendantStoragePaths(): array
    {
        $paths = [];
        $files = $this->files()->with('versions')->get();

        foreach ($files as $file) {
            foreach ($file->versions as $version) {
                $paths[] = $version->storage_path;
            }
        }

        foreach ($this->children as $child) {
            $paths = array_merge($paths, $child->allDescendantStoragePaths());
        }

        return $paths;
    }
}
