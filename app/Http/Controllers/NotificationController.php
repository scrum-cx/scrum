<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = $request->query('filter', 'all');

        if ($user->isManager()) {
            return view('notifications.index', [
                'user' => $user,
                'filter' => $filter,
                'notifications' => collect(),
                'unreadCount' => 0,
                'collisions' => collect(),
                'overdueItems' => collect(),
                'upcomingItems' => collect(),
            ]);
        }

        $scan = $this->notifications->syncForUser($user, sendEmail: false, emailOnNew: true);

        $query = AppNotification::where('user_id', $user->id)
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->latest('id');

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $items = $query->get();
        $unreadCount = AppNotification::where('user_id', $user->id)->whereNull('read_at')->count();

        return view('notifications.index', [
            'user' => $user,
            'filter' => $filter,
            'notifications' => $items,
            'unreadCount' => $unreadCount,
            'collisions' => $scan['collisions'],
            'overdueItems' => $scan['overdue'],
            'upcomingItems' => $scan['upcoming'],
        ]);
    }

    public function scanAndEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $result = $this->notifications->syncForUser($user, sendEmail: true);

        if ($result['emailed'] > 0) {
            $mailer = config('mail.default');
            $extra = $mailer === 'log'
                ? ' (saved to storage/logs/laravel.log while MAIL_MAILER=log)'
                : '';

            return back()->with('status', "Sent email warning digest with {$result['emailed']} alert(s) to {$user->email}{$extra}.");
        }

        return back()->with('status', 'All current deadline warnings have already been emailed.');
    }

    public function markRead(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);
        $notification->markRead();

        return back()->with('status', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        AppNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }

    public function destroy(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);
        $notification->delete();

        return back()->with('status', 'Notification removed.');
    }
}
