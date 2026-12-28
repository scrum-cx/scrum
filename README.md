# Scrum — Team Collaboration & Project Management Platform

**CSE470: Software Engineering** | Fall 2026 | Section 6 | Group 7  
**Repository:** https://github.com/scrum-cx/scrum

## Team Members & Contribution

| Member | Contribution | Assigned Features |
| :--- | :---: | :--- |
| **Sadman Hasan** | 33.33% | Project management, Manager dashboard & Admin analytics, Contribution tracking & reporting, Notifications & deadline warnings, Necessary external plugins |
| **Safwan Noor** | 33.33% | Onboarding page, Employee personal dashboard & Kanban board, Meetings & in-app call notes, Check-ins & peer feedback, AI individual & team updates |
| **Arnab Sen** | 33.33% | Team formation & invites, Communication features, File sharing & versioning, Support page, Payment gateway |

## Technology Stack

* **Backend (MVC):** PHP 8.2+ with **Laravel 12** (`app/Models`, `resources/views`, `app/Http/Controllers`)
* **Frontend:** Blade Templates, Tailwind CSS v4, Vite, Axios
* **Database:** MySQL (XAMPP/Laragon) or SQLite (default for quick local setup)
* **Real-time (Planned):** Laravel Reverb (local WebSockets)
* **PDF Export (Planned):** `barryvdh/laravel-dompdf`
* **In-App Calls (Planned):** Jitsi Meet (`meet.jit.si`)
* **AI Updates (Planned):** **Google Gemini API** (`gemini-3.5-flash-lite`, free tier via Google AI Studio)
* **Payments (Planned):** **Stripe** (Test Mode)

## Requirements

* PHP **8.2+** (e.g. XAMPP or Laragon)
* Composer
* Node.js & npm
* Git
* MySQL (optional; SQLite works out of the box)

## Local Setup (Windows / PowerShell)

1. **Install PHP & JS dependencies:**
   ```powershell
   composer install
   npm.cmd install
   ```
   *(If PowerShell allows script execution, `npm install` also works.)*

2. **Configure environment:**
   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. **Prepare the database:**
   * **SQLite (default):**
     ```powershell
     New-Item -ItemType File -Path database\database.sqlite -Force
     php artisan migrate
     ```
   * **MySQL (XAMPP/Laragon):** Uncomment `DB_HOST`, `DB_PORT`, `DB_DATABASE=scrum`, `DB_USERNAME`, `DB_PASSWORD` in `.env`, set `DB_CONNECTION=mysql`, create the `scrum` database, then run `php artisan migrate`.

4. **Build assets & start dev server:**
   ```powershell
   npm.cmd run build
   php artisan serve
   ```
   Or run server, queue, logs, and Vite together:
   ```powershell
   composer run dev
   ```

5. **Optional service keys in `.env`:**
   * **Stripe Test Mode:** Set `STRIPE_KEY`, `STRIPE_SECRET`, and `STRIPE_WEBHOOK_SECRET`.
   * **Gemini API (AI summaries):** Get a free API key from Google AI Studio and set `GEMINI_API_KEY` (and optionally `GEMINI_MODEL`, default `gemini-3.5-flash-lite`).
   * **Jitsi Meet:** Defaults to `meet.jit.si` via `JITSI_DOMAIN`.

## Testing

```powershell
php artisan test
```

## Architecture & Conventions

This repository follows strict **MVC** separation:
* `app/Models/` — Eloquent models, relationships, and data logic
* `app/Http/Controllers/` — Request handling, validation, and orchestration
* `resources/views/` — Blade templates and UI presentation
* `routes/` — Web and API route definitions
* `database/migrations/` — Schema migrations

## AI-Use Disclosure

*(To be updated before final submission with tools used, purpose, affected areas, and verification confirmation.)*
