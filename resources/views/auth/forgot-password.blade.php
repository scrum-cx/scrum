@extends('layouts.guest')

@section('title', 'Forgot password')

@section('content')
    @php
        $selectedAccountType = old('account_type', 'member');
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Reset your password</h1>
        <p class="mt-1 text-sm text-slate-500">Select the account type and email you want to reset.</p>
    </div>

    @if (session('status'))
        <div class="mb-5 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('demo_reset_url'))
        <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">Local dev reset link</p>
            <p class="mt-1 text-xs text-amber-800">SMTP is not configured yet, so you can open the generated reset link directly:</p>
            <a
                href="{{ session('demo_reset_url') }}"
                class="mt-2 inline-flex items-center rounded-md bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-500"
            >
                Open Reset Password Page &rarr;
            </a>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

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
                    <div class="rounded-xl border border-slate-200 px-4 py-2.5 text-center transition hover:border-slate-300 peer-checked:border-teal-600 peer-checked:bg-teal-50 peer-checked:ring-1 peer-checked:ring-teal-600">
                        <span class="block text-sm font-semibold text-slate-900">Manager</span>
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
                    <div class="rounded-xl border border-slate-200 px-4 py-2.5 text-center transition hover:border-slate-300 peer-checked:border-teal-600 peer-checked:bg-teal-50 peer-checked:ring-1 peer-checked:ring-teal-600">
                        <span class="block text-sm font-semibold text-slate-900">Member</span>
                    </div>
                </label>
            </div>
        </div>

        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                required
                autocomplete="email"
                placeholder="you@example.com"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <button
            type="submit"
            class="w-full rounded-lg bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500 cursor-pointer"
        >
            Send Reset Link
        </button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        <a href="{{ route('login') }}" class="font-semibold text-teal-700 hover:text-teal-600">&larr; Back to Log in</a>
    </div>
@endsection
