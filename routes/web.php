<?php

use App\Http\Controllers\AiSummaryController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ContributionController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GoogleIntegrationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportRequestController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamFolderController;
use App\Http\Controllers\TeamInviteController;
use App\Http\Controllers\TeamMemberController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('home')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'authenticate'])->name('login.attempt');

    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/home', [HomeController::class, 'index'])->name('home');
    Route::post('/ai-updates/generate', [AiSummaryController::class, 'generate'])->name('ai-updates.generate');

    // Profile Settings & Avatar Serving (both Manager and Member)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::get('/users/{user}/avatar', [ProfileController::class, 'avatar'])->name('users.avatar');

    // Billing & Optional Plus Subscription (Manager only — Stripe Checkout)
    Route::post('/billing/plus/checkout', [SubscriptionController::class, 'checkout'])->name('billing.checkout');
    Route::get('/billing/plus/success', [SubscriptionController::class, 'success'])->name('billing.success');
    Route::get('/billing/plus/cancel', [SubscriptionController::class, 'cancelCheckout'])->name('billing.cancel');
    Route::delete('/billing/plus', [SubscriptionController::class, 'destroy'])->name('billing.cancel-subscription');

    // Notifications & Deadline Collision Warnings
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/send-emails', [NotificationController::class, 'scanAndEmail'])->name('notifications.send-emails');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.mark-all-read');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    // Teams (creation, switching, settings)
    Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
    Route::get('/teams/create', [TeamController::class, 'create'])->name('teams.create');
    Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
    Route::get('/teams/join', [TeamInviteController::class, 'showJoinForm'])->name('teams.join');
    Route::post('/teams/join', [TeamInviteController::class, 'join'])->name('teams.join.submit');

    // Direct invite link URL
    Route::get('/invites/{token}', [TeamInviteController::class, 'showByToken'])->name('invites.show');
    Route::post('/invites/{token}', [TeamInviteController::class, 'acceptByToken'])->name('invites.accept');

    // Company-wide admin analytics (Manager only)
    Route::get('/analytics/company', [AnalyticsController::class, 'company'])->name('analytics.company');
    Route::get('/analytics/company/export/csv', [AnalyticsController::class, 'exportCompanyCsv'])->name('analytics.company.export.csv');
    Route::get('/analytics/company/print', [AnalyticsController::class, 'printCompanyView'])->name('analytics.company.print');
    Route::get('/analytics/company/export/sheets', [GoogleIntegrationController::class, 'exportCompanyAnalyticsToSheets'])->name('analytics.company.export.sheets');

    // Google OAuth callback & disconnect
    Route::get('/integrations/google/callback', [GoogleIntegrationController::class, 'callback'])->name('integrations.google.callback');
    Route::post('/integrations/google/disconnect', [GoogleIntegrationController::class, 'disconnect'])->name('integrations.google.disconnect');

    // Locked-team guard: only a free-tier manager's first created team stays operational;
    // additional teams lock on cancellation and automatically reopen on Plus re-subscription.
    Route::middleware('team.unlocked')->group(function () {
        Route::get('/teams/{team}', [TeamController::class, 'show'])->name('teams.show');
        Route::get('/teams/{team}/settings', [TeamController::class, 'settings'])->name('teams.settings');
        Route::put('/teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::post('/teams/{team}/invite/regenerate', [TeamController::class, 'regenerateInvite'])->name('teams.invite.regenerate');
        Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

        // Team members & roles
        Route::get('/teams/{team}/members', [TeamMemberController::class, 'index'])->name('teams.members.index');
        Route::patch('/teams/{team}/members/{member}/role', [TeamMemberController::class, 'updateRole'])->name('teams.members.role');
        Route::delete('/teams/{team}/members/{member}', [TeamMemberController::class, 'destroy'])->name('teams.members.destroy');
        Route::post('/teams/{team}/leave', [TeamMemberController::class, 'leave'])->name('teams.leave');

        // Projects under a team
        Route::get('/teams/{team}/projects/create', [ProjectController::class, 'create'])->name('teams.projects.create');
        Route::post('/teams/{team}/projects', [ProjectController::class, 'store'])->name('teams.projects.store');
        Route::get('/teams/{team}/projects/{project}', [ProjectController::class, 'show'])->name('teams.projects.show');
        Route::get('/teams/{team}/projects/{project}/settings', [ProjectController::class, 'settings'])->name('teams.projects.settings');
        Route::put('/teams/{team}/projects/{project}', [ProjectController::class, 'update'])->name('teams.projects.update');
        Route::delete('/teams/{team}/projects/{project}', [ProjectController::class, 'destroy'])->name('teams.projects.destroy');

        // Tasks on project Kanban board (To Do / Doing / Done)
        Route::post('/teams/{team}/projects/{project}/tasks', [TaskController::class, 'store'])->name('teams.projects.tasks.store');
        Route::patch('/teams/{team}/projects/{project}/tasks/{task}/status', [TaskController::class, 'updateStatus'])->name('teams.projects.tasks.status');
        Route::put('/teams/{team}/projects/{project}/tasks/{task}', [TaskController::class, 'update'])->name('teams.projects.tasks.update');
        Route::delete('/teams/{team}/projects/{project}/tasks/{task}', [TaskController::class, 'destroy'])->name('teams.projects.tasks.destroy');

        // Communication: Team group chat, DMs, media/files & polls
        Route::get('/teams/{team}/messages', [MessageController::class, 'index'])->name('teams.messages.index');
        Route::get('/teams/{team}/messages/feed', [MessageController::class, 'feed'])->name('teams.messages.feed');
        Route::post('/teams/{team}/messages', [MessageController::class, 'store'])->name('teams.messages.store');
        Route::get('/teams/{team}/messages/{message}/attachment', [MessageController::class, 'attachment'])->name('teams.messages.attachment');
        Route::delete('/teams/{team}/messages/{message}', [MessageController::class, 'destroy'])->name('teams.messages.destroy');
        Route::post('/teams/{team}/polls', [MessageController::class, 'storePoll'])->name('teams.polls.store');
        Route::post('/teams/{team}/polls/{poll}/vote', [MessageController::class, 'vote'])->name('teams.polls.vote');

        // Analytics Dashboard (team scope)
        Route::get('/teams/{team}/analytics', [AnalyticsController::class, 'index'])->name('teams.analytics.index');
        Route::get('/teams/{team}/analytics/export/csv', [AnalyticsController::class, 'exportCsv'])->name('teams.analytics.export.csv');
        Route::get('/teams/{team}/analytics/print', [AnalyticsController::class, 'printView'])->name('teams.analytics.print');
        Route::get('/teams/{team}/analytics/export/sheets', [GoogleIntegrationController::class, 'exportTeamAnalyticsToSheets'])->name('teams.analytics.export.sheets');

        // Contribution Tracking & Reporting ("See others contribution")
        Route::get('/teams/{team}/contributions', [ContributionController::class, 'index'])->name('teams.contributions.index');
        Route::get('/teams/{team}/contributions/print', [ContributionController::class, 'printView'])->name('teams.contributions.print');

        // Meetings: Scheduler, built-in WebRTC audio call & meeting notes
        Route::get('/teams/{team}/meetings', [MeetingController::class, 'index'])->name('teams.meetings.index');
        Route::post('/teams/{team}/meetings', [MeetingController::class, 'store'])->name('teams.meetings.store');
        Route::get('/teams/{team}/meetings/{meeting}', [MeetingController::class, 'show'])->name('teams.meetings.show');
        Route::post('/teams/{team}/meetings/{meeting}/start', [MeetingController::class, 'start'])->name('teams.meetings.start');
        Route::post('/teams/{team}/meetings/{meeting}/end', [MeetingController::class, 'end'])->name('teams.meetings.end');
        Route::patch('/teams/{team}/meetings/{meeting}/notes', [MeetingController::class, 'saveNotes'])->name('teams.meetings.notes');
        Route::post('/teams/{team}/meetings/{meeting}/webrtc/join', [MeetingController::class, 'webrtcJoin'])->name('teams.meetings.webrtc.join');
        Route::post('/teams/{team}/meetings/{meeting}/webrtc/signal', [MeetingController::class, 'webrtcSignal'])->name('teams.meetings.webrtc.signal');
        Route::get('/teams/{team}/meetings/{meeting}/webrtc/poll', [MeetingController::class, 'webrtcPoll'])->name('teams.meetings.webrtc.poll');
        Route::post('/teams/{team}/meetings/{meeting}/webrtc/leave', [MeetingController::class, 'webrtcLeave'])->name('teams.meetings.webrtc.leave');
        Route::delete('/teams/{team}/meetings/{meeting}', [MeetingController::class, 'destroy'])->name('teams.meetings.destroy');

        // Team Folder: File sharing & versioning + Google Drive export
        Route::get('/teams/{team}/folder', [TeamFolderController::class, 'index'])->name('teams.folder.index');
        Route::post('/teams/{team}/folder/folders', [TeamFolderController::class, 'storeFolder'])->name('teams.folder.folders.store');
        Route::delete('/teams/{team}/folder/folders/{folder}', [TeamFolderController::class, 'destroyFolder'])->name('teams.folder.folders.destroy');
        Route::post('/teams/{team}/folder/files', [TeamFolderController::class, 'storeFile'])->name('teams.folder.files.store');
        Route::get('/teams/{team}/folder/files/{file}', [TeamFolderController::class, 'showFile'])->name('teams.folder.files.show');
        Route::post('/teams/{team}/folder/files/{file}/versions', [TeamFolderController::class, 'storeVersion'])->name('teams.folder.files.versions.store');
        Route::post('/teams/{team}/folder/files/{file}/versions/{version}/restore', [TeamFolderController::class, 'restoreVersion'])->name('teams.folder.files.versions.restore');
        Route::get('/teams/{team}/folder/files/{file}/versions/{version}/download', [TeamFolderController::class, 'downloadVersion'])->name('teams.folder.files.versions.download');
        Route::delete('/teams/{team}/folder/files/{file}', [TeamFolderController::class, 'destroyFile'])->name('teams.folder.files.destroy');
        Route::get('/teams/{team}/folder/files/{file}/google-drive', [GoogleIntegrationController::class, 'addFileToDrive'])->name('teams.folder.files.drive');
        Route::get('/teams/{team}/folder/files/{file}/versions/{version}/google-drive', [GoogleIntegrationController::class, 'addFileToDrive'])->name('teams.folder.files.versions.drive');

        // Check-ins & Peer Feedback
        Route::get('/teams/{team}/feedback', [FeedbackController::class, 'index'])->name('teams.feedback.index');
        Route::post('/teams/{team}/feedback', [FeedbackController::class, 'storeFeedback'])->name('teams.feedback.store');
        Route::delete('/teams/{team}/feedback/{feedback}', [FeedbackController::class, 'destroyFeedback'])->name('teams.feedback.destroy');
        Route::post('/teams/{team}/check-ins', [FeedbackController::class, 'storeCheckIn'])->name('teams.checkins.store');

        // Support Requests
        Route::get('/teams/{team}/support', [SupportRequestController::class, 'index'])->name('teams.support.index');
        Route::post('/teams/{team}/support', [SupportRequestController::class, 'store'])->name('teams.support.store');
        Route::patch('/teams/{team}/support/{supportRequest}/solve', [SupportRequestController::class, 'solve'])->name('teams.support.solve');
        Route::patch('/teams/{team}/support/{supportRequest}/reopen', [SupportRequestController::class, 'reopen'])->name('teams.support.reopen');
        Route::delete('/teams/{team}/support/{supportRequest}', [SupportRequestController::class, 'destroy'])->name('teams.support.destroy');
    });
});
