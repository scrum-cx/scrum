<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class DeadlineWarningMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, \App\Models\AppNotification>  $alerts
     */
    public function __construct(
        public readonly User $user,
        public readonly Collection $alerts
    ) {}

    public function envelope(): Envelope
    {
        $collisionCount = $this->alerts->where('type', 'deadline_collision')->count();
        $deadlineCount = $this->alerts
            ->whereIn('type', ['deadline_collision', 'deadline_overdue', 'deadline_upcoming'])
            ->count();

        if ($collisionCount > 0) {
            $subject = "[Scrum] Deadline Warning: {$collisionCount} Cross-Project " . ($collisionCount === 1 ? 'Collision' : 'Collisions');
        } elseif ($deadlineCount === 0 && $this->alerts->count() === 1) {
            $subject = '[Scrum] ' . $this->alerts->first()->title;
        } else {
            $subject = '[Scrum] Task & Deadline Alerts (' . $this->alerts->count() . ')';
        }

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deadline-warning',
        );
    }
}
