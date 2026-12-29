<?php

namespace App\Providers;

use App\Models\AppNotification;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.partials.navbar', function ($view): void {
            $user = Auth::user();

            if (! $user || $user->isManager() || ! Schema::hasTable('app_notifications')) {
                $view->with([
                    'navNotifications' => collect(),
                    'navUnreadCount' => 0,
                ]);

                return;
            }

            if (Schema::hasTable('tasks') && Schema::hasTable('projects')) {
                app(NotificationService::class)->syncForUser($user, sendEmail: false, emailOnNew: true);
            }

            $navNotifications = AppNotification::where('user_id', $user->id)
                ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
                ->latest('id')
                ->limit(6)
                ->get();

            $navUnreadCount = AppNotification::where('user_id', $user->id)
                ->whereNull('read_at')
                ->count();

            $view->with([
                'navNotifications' => $navNotifications,
                'navUnreadCount' => $navUnreadCount,
            ]);
        });
    }
}
