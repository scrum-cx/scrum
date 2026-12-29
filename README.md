# Scrum — Team Collaboration & Project Management Platform

**CSE470: Software Engineering** | Fall 2026 | Section 6 | Group 7  
**Repository:** https://github.com/scrum-cx/scrum

## Team Members & Feature Assignments

| Member | Contribution | Assigned Features |
| :--- | :---: | :--- |
| **Sadman Hasan** | 33.33% | Project management, Manager dashboard & Admin analytics, Contribution tracking & reporting, Notifications & deadline warnings, Necessary external plugins (Google Sheets & Google Drive) |
| **Safwan Noor** | 33.33% | Onboarding page (Home Checklist & Pending Tasks), Employee personal dashboard & Kanban board, Meetings & in-app audio call notes, AI individual & team updates, Payment gateway (Optional Plus plan) |
| **Arnab Sen** | 33.33% | Team formation & invites, Communication features, File sharing & versioning, Support page, Check-ins & peer feedback |

## Tech Stack & Integrations

* **Backend (MVC):** PHP 8.2+ with **Laravel 12** (`laravel/framework ^12.0`) — zero extra Composer packages required for third-party APIs (uses Laravel's built-in `Http` client)
* **Frontend:** Blade Templates, **Tailwind CSS v4**, **Vite 7**, Vanilla JS, Axios
* **Database:** **SQLite** (default, zero-setup) or MySQL
* **File Storage:** Private `local` disk (`storage/app/private`) with auth-guarded streaming routes (avatars, message attachments, and Team Folder versions)
* **Real-time Messaging:** Database-backed AJAX polling every 3s (`resources/js/messages.js`)
* **PDF Reporting:** Print-ready Blade views with `window.print()` (analytics & contribution reports)
* **In-App Audio Calls:** **Built-in WebRTC** peer-to-peer audio rooms using Laravel DB signaling (`1.5s` polling, mute/speaking indicators, glare-free offer handshake) with live shared meeting notes
* **AI Weekly Summaries:** **Google Gemini REST API** (`gemini-3.5-flash-lite` primary, `gemini-3.1-flash-lite` backup, rule-based Smart Fallback)
* **Google Sheets & Drive:** **Google OAuth 2.0** + Sheets API v4 & Drive API v3 (`multipart/related` upload)
* **Payments:** **Stripe Checkout (Test Mode)** — Free tier allows 1 team per manager; **Plus** unlocks unlimited teams; cancelling locks additional teams until re-subscribed
* **Email Alerts:** Laravel Mail over **Gmail SMTP** (or `log` driver during local dev)
* **Testing:** PHPUnit 11 (`php artisan test`)

## Requirements

* **PHP 8.2+** (on Windows, installing [XAMPP](https://www.apachefriends.org/) works out of the box — you do **not** need to start Apache or MySQL; make sure `C:\xampp\php` is in your `PATH`)
* **Composer** — [getcomposer.org](https://getcomposer.org/download/)
* **Node.js (LTS)** (includes `npm`) — [nodejs.org](https://nodejs.org/)
* **SQLite** (default, enabled in PHP) or MySQL

Verify installation in a **new** terminal:
```powershell
php -v
composer -V
node -v
```

## Copying / Moving to Another PC

* **Zip/copy without heavy folders:** Exclude `vendor/` and `node_modules/` — they will be recreated by `composer install` and `npm.cmd install`.
* **Do not share your `.env` publicly:** It contains personal API keys (Gemini, Google, Stripe, Gmail). On the new PC, create a fresh `.env` from `.env.example`.
* **Optional existing data:** To keep existing test accounts, teams, and uploads, also copy `database/database.sqlite` and `storage/app/private/`. Leave them out for a clean database.

## Local Setup (Windows / PowerShell)

Open PowerShell **inside the `Scrum` folder** and run:

1. **Install PHP & JS dependencies:**
   ```powershell
   composer install
   npm.cmd install
   ```

2. **Configure environment (skip if you copied an existing `.env`):**
   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. **Create database & run migrations:**
   ```powershell
   if (-not (Test-Path database\database.sqlite)) { New-Item -ItemType File -Path database\database.sqlite -Force }
   php artisan migrate
   ```
   *(To use MySQL instead, switch `DB_CONNECTION=mysql` and uncomment the `DB_*` lines in `.env` before running `php artisan migrate`.)*

4. **Build frontend assets & start the server:**
   ```powershell
   npm.cmd run build
   php artisan serve
   ```
   Open **http://127.0.0.1:8000** in your browser.  
   *(Or run server, queue, logs, and Vite together with `composer run dev`.)*

> **macOS / Linux:** Replace `Copy-Item` with `cp .env.example .env`, the SQLite command with `touch database/database.sqlite`, and `npm.cmd` with `npm`.

## Quick Troubleshooting

* **`php` is not recognized:** Add `C:\xampp\php` to Windows **Environment Variables → Path** and reopen PowerShell (or invoke `C:\xampp\php\php.exe artisan serve`).
* **`npm.ps1 cannot be loaded because running scripts is disabled`:** Use `npm.cmd` instead of `npm`.
* **`Vite manifest not found`:** Run `npm.cmd run build`.
* **`No application encryption key`:** Run `php artisan key:generate`.
* **SQLite driver error:** In `C:\xampp\php\php.ini`, uncomment `;extension=pdo_sqlite` and `;extension=sqlite3` (remove `;`), save, and retry.
* **Port `8000` already in use:** Run `php artisan serve --port=8001` (and update `GOOGLE_REDIRECT_URI` in `.env` if using Google OAuth).
* **Stale caches after moving PCs:** Run `php artisan optimize:clear`.

## Environment Variables (`.env`)

The app **runs immediately without any external keys** (AI uses Smart Fallback, emails save to `storage/logs/laravel.log`, and built-in WebRTC audio calls work out of the box). Configure only the integrations you want to test live, then restart `php artisan serve`:

| Integration | Keys | Notes |
| :--- | :--- | :--- |
| **Timezone** | `APP_TIMEZONE=Asia/Dhaka` | Default in `config/app.php` so `"Due today"` matches local date |
| **Gemini AI** | `GEMINI_API_KEY`, `GEMINI_MODEL` | Free key from Google AI Studio; defaults to `gemini-3.5-flash-lite`. Run `php artisan scrum:gemini-models` to inspect available models |
| **Google Sheets & Drive** | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Enable **Google Sheets API** & **Google Drive API** with scopes `spreadsheets` and `drive.file`. Redirect URI: `http://127.0.0.1:8000/integrations/google/callback` |
| **Stripe Test Mode** | `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_PLUS_PRICE_ID`, `STRIPE_PLUS_AMOUNT_CENTS`, `STRIPE_CURRENCY` | Only `STRIPE_SECRET` (`sk_test_...`) is required; defaults to `$9.00/month` USD using dynamic `price_data` |
| **Email (Gmail SMTP)** | `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME="Scrum"` | Use a 16-char Google App Password with 2-Step Verification enabled; `MAIL_FROM_ADDRESS` must match `MAIL_USERNAME` |

## Where Everything Belongs

### Feature-to-File Map

| Feature | Controllers / Middleware | Models / Services / Commands | Views & JS | Tests |
| :--- | :--- | :--- | :--- | :--- |
| **Auth (Dual Manager/Member Accounts)** | `Auth/LoginController.php`, `Auth/RegisterController.php`, `Auth/PasswordResetController.php` | `User.php` | `auth/*.blade.php`, `layouts/guest.blade.php` | `AuthAndCorePagesTest.php` |
| **Home (AI Summary, Checklist, Pending Tasks)** | `HomeController.php`, `AiSummaryController.php` | `AiUpdate.php`, `AiSummaryService.php`, `Console/Commands/ListGeminiModels.php` | `home/index.blade.php` | `AiSummaryTest.php`, `AuthAndCorePagesTest.php` |
| **Profile Settings & Avatars** | `ProfileController.php` | `User.php` (`avatarUrl()`) | `profile/edit.blade.php`, `app.js` | `ProfileSettingsTest.php` |
| **Team Formation, Roles & Invites** | `TeamController.php`, `TeamMemberController.php`, `TeamInviteController.php` | `Team.php`, `TeamMember.php` | `teams/{manager,member,create,join,invite,members,settings-manager,settings-member}.blade.php` | `TeamFormationAndInvitesTest.php` |
| **Project Management** | `ProjectController.php` | `Project.php` | `projects/{create,settings}.blade.php` | `ProjectManagementTest.php` |
| **Tasks & Kanban Board** | `TaskController.php` | `Task.php` | `teams/partials/board-preview.blade.php`, `analytics/member.blade.php` | `EmployeeDashboardAndTasksTest.php` |
| **Manager, Company & Member Analytics** | `AnalyticsController.php` | `AnalyticsService.php` | `analytics/{manager,company,member,print}.blade.php`, `analytics/partials/trend-chart.blade.php` | `AnalyticsDashboardTest.php`, `EmployeeDashboardAndTasksTest.php` |
| **Google Sheets & Drive Integration** | `GoogleIntegrationController.php` | `GoogleIntegrationService.php` | Buttons in `analytics/*.blade.php` and `folder/{index,show}.blade.php` | `GoogleIntegrationTest.php` |
| **Communication (Chat, Media, Polls)** | `MessageController.php` | `Message.php`, `Poll.php`, `PollOption.php`, `PollVote.php` | `messages/index.blade.php`, `teams/partials/messages-sidebar.blade.php`, `resources/js/messages.js` | `CommunicationFeaturesTest.php` |
| **Contribution Tracking & PDF Report** | `ContributionController.php` | `ContributionService.php` | `contributions/{index,print}.blade.php` | `ContributionTrackingTest.php` |
| **Meetings, Audio Calls & Notes** | `MeetingController.php` | `Meeting.php`, `MeetingParticipant.php`, `MeetingSignal.php` | `meetings/{index,show}.blade.php`, `teams/partials/ongoing-call-banner.blade.php`, `resources/js/meetings.js` | `MeetingsTest.php` |
| **Team Folder (File Sharing & Versioning)** | `TeamFolderController.php` | `TeamFolder.php`, `TeamFile.php`, `TeamFileVersion.php` | `folder/{index,show}.blade.php` | `TeamFolderTest.php` |
| **Notifications & Deadline Emails (Members)** | `NotificationController.php` | `AppNotification.php`, `NotificationService.php`, `Mail/DeadlineWarningMail.php`, `Console/Commands/SendDeadlineWarnings.php` | `notifications/index.blade.php`, `emails/deadline-warning.blade.php`, `layouts/partials/navbar.blade.php` | `NotificationsAndDeadlinesTest.php` |
| **Check-ins & Anonymous Peer Feedback** | `FeedbackController.php` | `WeeklyCheckIn.php`, `PeerFeedback.php` | `feedback/index.blade.php` | `CheckInsAndFeedbackTest.php` |
| **Support Requests** | `SupportRequestController.php` | `SupportRequest.php` | `support/index.blade.php` | `SupportRequestsTest.php` |
| **Stripe Plus Plan & Team Lock Guard** | `SubscriptionController.php`, `Middleware/EnsureTeamIsUnlocked.php` | `StripeSubscriptionService.php`, `User.php` (`isPlus`, `canCreateTeam`), `Team.php` (`isLocked`) | `profile/edit.blade.php` (`#billing`), `teams/{create,locked,settings-manager}.blade.php` | `BillingAndPlanLimitTest.php` |

### Directory Overview

```text
app/
├── Console/Commands/   # scrum:send-deadline-warnings, scrum:gemini-models
├── Http/
│   ├── Controllers/    # Strict MVC controllers (plus Auth/ controllers)
│   └── Middleware/     # EnsureTeamIsUnlocked (locks extra teams on Free tier)
├── Mail/               # DeadlineWarningMail mailable
├── Models/             # Eloquent models & relationships
├── Providers/          # AppServiceProvider (navbar notifications view composer)
└── Services/           # Business logic & API clients (AI, Analytics, Contribution, Google, Notifications, Stripe)
config/                 # App, mail, filesystems, and third-party service config (services.php)
database/migrations/    # 16 schema migrations (users, teams, projects, tasks, messaging, meetings + WebRTC, files, notifications, feedback, support, ai_updates, billing)
resources/
├── js/                 # app.js, bootstrap.js, messages.js, meetings.js
└── views/              # Blade templates organized by feature + shared layouts/
routes/
├── console.php         # Daily 08:00 schedule for scrum:send-deadline-warnings
└── web.php             # All authenticated, guest, and team.unlocked route groups
tests/Feature/          # 17 feature test files (69 tests, 782 assertions)
```

## Useful Artisan Commands

```powershell
php artisan test                        # Run full PHPUnit test suite
php artisan scrum:send-deadline-warnings # Manually scan member deadlines & send email digests
php artisan scrum:gemini-models         # List Gemini models available for your API key
php artisan schedule:work               # Run Laravel's scheduler locally (optional)
```
