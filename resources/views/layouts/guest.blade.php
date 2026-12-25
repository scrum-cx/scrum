<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Scrum') — Scrum</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
        <a href="{{ route('login') }}" class="mb-7 inline-flex items-center gap-3 group">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-600 text-lg font-bold text-white shadow-sm transition group-hover:bg-teal-500">
                S
            </span>
            <span class="text-2xl font-bold tracking-tight text-slate-900">Scrum</span>
        </a>

        <main class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            @yield('content')
        </main>

        <p class="mt-6 text-xs text-slate-500">
            CSE470 Group 7 &middot; Team Collaboration &amp; Project Management Platform
        </p>
    </div>
</body>
</html>
