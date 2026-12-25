@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    @php
        $selectedAccountType = old('account_type', session('prefill_account_type', 'member'));
        $prefillEmail = old('email', session('prefill_email', ''));
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Sign in to Scrum</h1>
        <p class="mt-1 text-sm text-slate-500">Choose your account type first, then enter your credentials.</p>
    </div>

    @if (session('status'))
        <div class="mb-5 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" class="space-y-5">
        @csrf

        {{-- Account Type Selector (First per spec) --}}
        <div>
            <span class="mb-2 block text-sm font-semibold text-slate-700">Account type</span>
            <div class="grid grid-cols-2 gap-3">
                <label class="cursor-pointer">
                    <input
                        type="radio"
                        name="account_type"
                        value="manager"
                        class="peer sr-only"
                        @checked($selectedAccountType === 'manager')
                    >
                    <div class="rounded-xl border border-slate-200 px-4 py-3 text-center transition hover:border-slate-300 peer-checked:border-teal-600 peer-checked:bg-teal-50 peer-checked:ring-1 peer-checked:ring-teal-600">
                        <span class="block text-sm font-semibold text-slate-900">Manager</span>
                        <span class="mt-0.5 block text-[11px] text-slate-500">Create &amp; oversee teams</span>
                    </div>
                </label>

                <label class="cursor-pointer">
                    <input
                        type="radio"
                        name="account_type"
                        value="member"
                        class="peer sr-only"
                        @checked($selectedAccountType !== 'manager')
                    >
                    <div class="rounded-xl border border-slate-200 px-4 py-3 text-center transition hover:border-slate-300 peer-checked:border-teal-600 peer-checked:bg-teal-50 peer-checked:ring-1 peer-checked:ring-teal-600">
                        <span class="block text-sm font-semibold text-slate-900">Member</span>
                        <span class="mt-0.5 block text-[11px] text-slate-500">Join teams &amp; tasks</span>
                    </div>
                </label>
            </div>
        </div>

        {{-- Email --}}
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ $prefillEmail }}"
                required
                autocomplete="email"
                placeholder="you@example.com"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        {{-- Password --}}
        <div>
            <div class="mb-1.5 flex items-center justify-between">
                <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                <a href="{{ route('password.request') }}" class="text-xs font-semibold text-teal-700 hover:text-teal-600">
                    Forgot password?
                </a>
            </div>
            <input
                id="password"
                name="password"
                type="password"
                required
                autocomplete="current-password"
                placeholder="Enter your password"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
            <input
                type="checkbox"
                name="remember"
                value="1"
                class="h-4 w-4 rounded border-slate-300 text-teal-600 focus:ring-teal-600"
            >
            <span>Keep me signed in</span>
        </label>

        <button
            type="submit"
            class="w-full rounded-lg bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-600/40 cursor-pointer"
        >
            Log in
        </button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-5 text-center">
        <p class="mb-2.5 text-xs text-slate-500">Don&rsquo;t have an account yet?</p>
        <a
            href="{{ route('register') }}"
            class="inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
        >
            Register
        </a>
    </div>
@endsection
