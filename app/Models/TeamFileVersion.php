<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamFileVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_file_id',
        'version_number',
        'storage_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'note',
        'uploaded_by',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(TeamFile::class, 'team_file_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function formattedSize(): string
    {
        if ($this->size_bytes >= 1048576) {
            return number_format($this->size_bytes / 1048576, 1) . ' MB';
        }

        if ($this->size_bytes >= 1024) {
            return number_format($this->size_bytes / 1024, 0) . ' KB';
        }

        return $this->size_bytes . ' B';
    }

    public function isInlinePreviewable(): bool
    {
        if (! $this->mime_type || $this->mime_type === 'image/svg+xml') {
            return false;
        }

        return str_starts_with($this->mime_type, 'image/')
            || str_starts_with($this->mime_type, 'video/')
            || str_starts_with($this->mime_type, 'audio/')
            || in_array($this->mime_type, ['application/pdf', 'text/plain'], true);
    }
}
