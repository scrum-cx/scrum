<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Message extends Model
{
    use HasFactory;

    public const TYPE_TEXT = 'text';

    public const TYPE_MEDIA = 'media';

    public const TYPE_POLL = 'poll';

    protected $fillable = [
        'team_id',
        'sender_id',
        'recipient_id',
        'type',
        'body',
        'attachment_path',
        'attachment_name',
        'attachment_mime',
        'attachment_size',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function poll(): HasOne
    {
        return $this->hasOne(Poll::class);
    }

    public function isTeamMessage(): bool
    {
        return $this->recipient_id === null;
    }

    public function isDm(): bool
    {
        return $this->recipient_id !== null;
    }

    public function isImageAttachment(): bool
    {
        return $this->attachment_mime !== null
            && str_starts_with($this->attachment_mime, 'image/')
            && ! str_contains(strtolower($this->attachment_mime), 'svg');
    }

    public function isVideoAttachment(): bool
    {
        return $this->attachment_mime !== null && str_starts_with($this->attachment_mime, 'video/');
    }

    public function isAudioAttachment(): bool
    {
        return $this->attachment_mime !== null && str_starts_with($this->attachment_mime, 'audio/');
    }

    public function attachmentUrl(bool $download = false): ?string
    {
        if (! $this->attachment_path) {
            return null;
        }

        $params = [
            'team' => $this->team_id,
            'message' => $this->id,
        ];

        if ($download) {
            $params['download'] = 1;
        }

        return route('teams.messages.attachment', $params);
    }

    public function formattedAttachmentSize(): ?string
    {
        if ($this->attachment_size === null) {
            return null;
        }

        if ($this->attachment_size >= 1048576) {
            return number_format($this->attachment_size / 1048576, 1) . ' MB';
        }

        if ($this->attachment_size >= 1024) {
            return number_format($this->attachment_size / 1024, 0) . ' KB';
        }

        return $this->attachment_size . ' B';
    }

    public function previewText(): string
    {
        if ($this->type === self::TYPE_POLL && $this->poll) {
            return 'Poll: ' . $this->poll->question;
        }

        if ($this->body) {
            return $this->body;
        }

        if ($this->attachment_name) {
            return 'Attachment: ' . $this->attachment_name;
        }

        return 'Message';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(User $viewer): array
    {
        $isOwner = $this->team && $this->team->isOwnedBy($viewer);
        $isMine = (int) $this->sender_id === (int) $viewer->id;

        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender?->name ?? 'Unknown',
            'sender_initials' => $this->sender?->initials() ?? 'U',
            'recipient_id' => $this->recipient_id,
            'type' => $this->type,
            'body' => $this->body,
            'is_mine' => $isMine,
            'can_delete' => $isMine || $isOwner,
            'created_at_human' => $this->created_at?->format('M j, g:i A') ?? '',
            'delete_url' => route('teams.messages.destroy', [
                'team' => $this->team_id,
                'message' => $this->id,
            ]),
            'attachment' => $this->attachment_path ? [
                'name' => $this->attachment_name,
                'mime' => $this->attachment_mime,
                'size' => $this->formattedAttachmentSize(),
                'is_image' => $this->isImageAttachment(),
                'is_video' => $this->isVideoAttachment(),
                'is_audio' => $this->isAudioAttachment(),
                'url' => $this->attachmentUrl(false),
                'download_url' => $this->attachmentUrl(true),
            ] : null,
            'poll' => $this->poll ? $this->poll->toPayload($this->team_id, (int) $viewer->id) : null,
        ];
    }
}
