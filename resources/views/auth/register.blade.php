@extends('layouts.guest')

@section('title', 'Register')

@section('content')
    @php
        $selectedAccountType = old('account_type', 'member');
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Create your account</h1>
        <p class="mt-1 text-sm text-slate-500">Choose whether this account is a Manager or a Member.</p>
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

    <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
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
            <p class="mt-2 text-xs text-slate-500">
                You can use the same email to create both a Manager and a Member account.
            </p>
        </div>

        {{-- Email --}}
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

        {{-- Name --}}
        <div>
            <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">Name</label>
            <input
                id="name"
                name="name"
                type="text"
                value="{{ old('name') }}"
                required
                autocomplete="name"
                placeholder="Your full name"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        {{-- Password --}}
        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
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

        {{-- Confirm Password --}}
        <div>
            <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">Confirm Password</label>
            <input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                required
                autocomplete="new-password"
                placeholder="Re-enter your password"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
            >
        </div>

        <button
            type="submit"
            class="mt-2 w-full rounded-lg bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-600/40 cursor-pointer"
        >
            Create Account
        </button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        Already have an account?
        <a href="{{ route('login') }}" class="font-semibold text-teal-700 hover:text-teal-600">Log in</a>
    </div>
@endsection
