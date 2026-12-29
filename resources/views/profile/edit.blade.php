@extends('layouts.app')

@section('title', 'Profile Settings')

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('home') }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Home</span>
            </a>

            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $user->isManager() ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                {{ $user->roleLabel() }} Account
            </span>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3.5 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        @if (session('password_status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3.5 text-sm font-medium text-teal-900">
                {{ session('password_status') }}
            </div>
        @endif

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Profile Settings</h1>
            <p class="mt-1 text-sm text-slate-500">
                Update your profile picture, display name, email address, and password.
            </p>
        </div>

        {{-- Profile Details & Picture --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Profile Information</h2>
            <p class="mt-1 text-xs text-slate-500">
                Click your picture to open the image picker (JPG, PNG, WebP, or GIF, max 4 MB).
            </p>

            <form
                method="POST"
                action="{{ route('profile.update') }}"
                enctype="multipart/form-data"
                class="mt-6 space-y-5"
            >
                @csrf
                @method('PUT')

                {{-- Picture Picker --}}
                <div class="flex flex-wrap items-center gap-5 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <label
                        for="profile-avatar-input"
                        class="group relative h-20 w-20 shrink-0 cursor-pointer overflow-hidden rounded-full border-2 border-white shadow-sm ring-1 ring-slate-200 transition hover:ring-teal-500"
                        title="Click to choose a new profile picture"
                    >
                        <img
                            id="profile-avatar-preview"
                            src="{{ $user->avatarUrl() ?? '' }}"
                            alt="{{ $user->name }}"
                            class="h-full w-full object-cover {{ $user->avatarUrl() ? '' : 'hidden' }}"
                        >
                        <span
                            id="profile-avatar-initials"
                            class="flex h-full w-full items-center justify-center text-xl font-bold text-white {{ $user->isManager() ? 'bg-indigo-600' : 'bg-teal-600' }} {{ $user->avatarUrl() ? 'hidden' : '' }}"
                        >
                            {{ $user->initials() }}
                        </span>
                        <span class="absolute inset-0 flex items-center justify-center bg-slate-950/45 text-[11px] font-semibold text-white opacity-0 transition group-hover:opacity-100">
                            Change
                        </span>
                    </label>

                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <label
                                for="profile-avatar-input"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-slate-800"
                            >
                                Change Picture
                            </label>
                            <input
                                id="profile-avatar-input"
                                name="avatar"
                                type="file"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                data-avatar-input
                                data-avatar-preview="profile-avatar-preview"
                                data-avatar-initials="profile-avatar-initials"
                                data-avatar-filename="profile-avatar-filename"
                                class="sr-only"
                            >
                            @if ($user->avatarUrl())
                                <button
                                    type="submit"
                                    form="remove-avatar-form"
                                    class="rounded-lg border border-rose-200 bg-white px-3.5 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                                >
                                    Remove Picture
                                </button>
                            @endif
                        </div>

                        <p id="profile-avatar-filename" class="truncate text-xs text-slate-500">
                            {{ $user->avatarUrl() ? 'Click Save Changes after selecting a new picture.' : 'No picture uploaded yet — initials are shown.' }}
                        </p>

                        @error('avatar')
                            <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                {{-- Name --}}
                <div>
                    <label for="profile-name" class="block text-sm font-semibold text-slate-700">Full Name</label>
                    <input
                        id="profile-name"
                        name="name"
                        type="text"
                        value="{{ old('name', $user->name) }}"
                        required
                        maxlength="255"
                        autocomplete="name"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                    @error('name')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Email --}}
                <div>
                    <label for="profile-email" class="block text-sm font-semibold text-slate-700">Email Address</label>
                    <input
                        id="profile-email"
                        name="email"
                        type="email"
                        value="{{ old('email', $user->email) }}"
                        required
                        maxlength="255"
                        autocomplete="email"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                    <p class="mt-1 text-xs text-slate-500">
                        You may still use the same email for a separate {{ $user->isManager() ? 'Member' : 'Manager' }} account.
                    </p>
                    @error('email')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button
                        type="submit"
                        class="rounded-lg bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                    >
                        Save Changes
                    </button>
                </div>
            </form>

            @if ($user->avatarUrl())
                <form id="remove-avatar-form" method="POST" action="{{ route('profile.avatar.destroy') }}" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endif
        </section>

        {{-- Plan & Billing (Manager Only) --}}
        @if ($user->isManager())
            <section id="billing" class="rounded-2xl border {{ $user->isPlus() ? 'border-indigo-200 bg-indigo-50/40' : 'border-slate-200 bg-white' }} p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-slate-900">Plan &amp; Subscription</h2>
                            @if ($user->isPlus())
                                <span class="rounded-full bg-indigo-600 px-2.5 py-0.5 text-[11px] font-bold text-white">
                                    Plus Active
                                </span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700">
                                    Free Tier
                                </span>
                            @endif
                            @if ($stripeTestMode)
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800">
                                    Test Mode
                                </span>
                            @endif
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            @if ($user->isPlus())
                                You are subscribed to the <strong>Plus</strong> tier &middot; {{ $ownedTeamsCount }} {{ Str::plural('team', $ownedTeamsCount) }} created (Unlimited).
                            @else
                                Free tier includes <strong>1 team</strong> ({{ $ownedTeamsCount }} / {{ \App\Models\User::FREE_TEAM_LIMIT }} used). Subscribe to <strong>Plus</strong> to create more teams.
                            @endif
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="text-lg font-bold text-slate-900">{{ $user->isPlus() ? $plusPriceLabel : '$0 / month' }}</p>
                        @if ($user->isPlus() && $user->subscription_ends_at)
                            <p class="text-[11px] text-slate-500">Current period ends {{ $user->subscription_ends_at->format('M j, Y') }}</p>
                        @endif
                    </div>
                </div>

                @if (session('billing_status'))
                    <div class="mt-4 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm font-medium text-teal-900">
                        {{ session('billing_status') }}
                    </div>
                @endif

                @if (session('billing_notice'))
                    <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700">
                        {{ session('billing_notice') }}
                    </div>
                @endif

                @error('billing')
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                        {{ $message }}
                    </div>
                @enderror

                @if ($user->isPlus())
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-indigo-200/70 pt-4">
                        <p class="text-xs text-slate-600">
                            Cancelling immediately returns your account to the Free tier (1-team limit for creating new teams).
                        </p>
                        <form
                            method="POST"
                            action="{{ route('billing.cancel-subscription') }}"
                            onsubmit="return confirm('Cancel your Plus subscription and return to the Free tier?');"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                class="rounded-lg border border-rose-200 bg-white px-4 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                            >
                                Cancel Subscription
                            </button>
                        </form>
                    </div>
                @else
                    <div class="mt-5 grid gap-4 rounded-xl border border-indigo-100 bg-indigo-50/50 p-4 sm:flex sm:items-center sm:justify-between">
                        <div class="space-y-1.5">
                            <p class="text-sm font-bold text-indigo-950">Scrum Plus &mdash; {{ $plusPriceLabel }}</p>
                            <ul class="space-y-1 text-xs text-indigo-900">
                                <li>&#10003; Create unlimited teams (Free tier allows 1 team)</li>
                                <li>&#10003; Manage all teams &amp; projects from one Manager account</li>
                                <li>&#10003; Secure checkout via Stripe &mdash; cancel anytime</li>
                            </ul>
                            @unless ($stripeConfigured)
                                <p class="pt-1 text-[11px] font-medium text-amber-800">
                                    Stripe keys not detected yet &mdash; add <code class="font-mono">STRIPE_SECRET</code> in <code class="font-mono">.env</code> to enable checkout.
                                </p>
                            @endunless
                        </div>

                        <form method="POST" action="{{ route('billing.checkout') }}" class="shrink-0">
                            @csrf
                            <button
                                type="submit"
                                class="w-full rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500 cursor-pointer sm:w-auto"
                            >
                                Subscribe to Plus
                            </button>
                        </form>
                    </div>
                @endif
            </section>
        @endif

        {{-- Change Password --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Change Password</h2>
            <p class="mt-1 text-xs text-slate-500">
                Use a strong password with at least 8 characters.
            </p>

            <form method="POST" action="{{ route('profile.password.update') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="current-password" class="block text-sm font-semibold text-slate-700">Current Password</label>
                    <input
                        id="current-password"
                        name="current_password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                    @error('current_password')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="new-password" class="block text-sm font-semibold text-slate-700">New Password</label>
                        <input
                            id="new-password"
                            name="password"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                        @error('password')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new-password-confirmation" class="block text-sm font-semibold text-slate-700">Confirm New Password</label>
                        <input
                            id="new-password-confirmation"
                            name="password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                    </div>
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
                    >
                        Update Password
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
