<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendDeadlineWarnings extends Command
{
    protected $signature = 'scrum:send-deadline-warnings {--no-email : Generate in-app alerts only without sending emails}';

    protected $description = 'Scan all users for upcoming, overdue, and cross-project colliding deadlines and send warnings';

    public function handle(NotificationService $notifications): int
    {
        $sendEmail = ! $this->option('no-email');
        $totalCreated = 0;
        $totalEmailed = 0;

        User::query()
            ->where('account_type', User::ROLE_MEMBER)
            ->orderBy('id')
            ->chunk(100, function ($users) use ($notifications, $sendEmail, &$totalCreated, &$totalEmailed): void {
            foreach ($users as $user) {
                $result = $notifications->syncForUser($user, sendEmail: $sendEmail);
                $totalCreated += $result['created'];
                $totalEmailed += $result['emailed'];
            }
        });

        $this->info("Deadline scan complete: {$totalCreated} new in-app alert(s), {$totalEmailed} alert(s) emailed.");

        return self::SUCCESS;
    }
}
