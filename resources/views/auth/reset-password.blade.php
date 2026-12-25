@extends('layouts.guest')

@section('title', 'Set new password')

@section('content')
    @php
        $resolvedAccountType = old('account_type', $account_type);
        $resolvedEmail = old('email', $email);
    @endphp

    <div class="mb-6">
        <div class="mb-2 flex items-center justify-between gap-2">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Set new password</h1>
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $resolvedAccountType === 'manager' ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                {{ $resolvedAccountType === 'manager' ? 'Manager' : 'Member' }}
            </span>
        </div>
        <p class="text-sm text-slate-500">Choose a new password for your {{ $resolvedAccountType === 'manager' ? 'Manager' : 'Member' }} account.</p>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <ul class="list-disc space-y-1 pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="account_type" value="{{ $resolvedAccountType }}">

        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ $resolvedEmail }}"
                required
                autocomplete="email"
                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">New Password</label>
            <input
                id="password"
                name="password"
                type="password"
                required
                autocomplete="new-password"
                placeholder="Minimum 8 characters"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <div>
            <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">Confirm New Password</label>
            <input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                required
                autocomplete="new-password"
                placeholder="Re-enter your new password"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <button
            type="submit"
            class="mt-2 w-full rounded-lg bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500 cursor-pointer"
        >
            Reset Password
        </button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        <a href="{{ route('login') }}" class="font-semibold text-teal-700 hover:text-teal-600">&larr; Back to Log in</a>
    </div>
@endsection
