<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\StripeSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    public function edit(Request $request, StripeSubscriptionService $stripe): View
    {
        $user = $request->user();
        $ownedTeamsCount = $user->isManager() ? $user->createdTeams()->count() : 0;

        return view('profile.edit', [
            'user' => $user,
            'ownedTeamsCount' => $ownedTeamsCount,
            'stripeConfigured' => $stripe->isConfigured(),
            'stripeTestMode' => $stripe->isTestMode(),
            'plusPriceLabel' => $stripe->monthlyPriceLabel(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique('users')
                        ->where(fn ($query) => $query->where('account_type', $user->account_type))
                        ->ignore($user->id),
                ],
                'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            ],
            [
                'email.unique' => 'Another ' . $user->roleLabel() . ' account is already using this email address.',
                'avatar.mimes' => 'Profile picture must be a JPG, PNG, WebP, or GIF image.',
                'avatar.max' => 'Profile picture must be 4 MB or smaller.',
            ]
        );

        $updates = [
            'name' => trim($validated['name']),
            'email' => $validated['email'],
        ];

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                $extension = 'png';
            }

            $newPath = 'avatars/' . $user->id . '-' . Str::uuid() . '.' . $extension;
            Storage::disk('local')->putFileAs(
                'avatars',
                $file,
                basename($newPath)
            );

            $this->deleteStoredAvatar($user->avatar_path);
            $updates['avatar_path'] = $newPath;
        }

        $user->forceFill($updates)->save();

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Profile settings updated successfully.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        $this->deleteStoredAvatar($user->avatar_path);
        $user->forceFill(['avatar_path' => null])->save();

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Profile picture removed.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate(
            [
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
            ],
            [
                'current_password.current_password' => 'Your current password is incorrect.',
                'password.different' => 'Please choose a new password different from your current password.',
            ]
        );

        $user->forceFill([
            'password' => $validated['password'],
        ])->save();

        $request->session()->regenerate();

        return redirect()
            ->route('profile.edit')
            ->with('password_status', 'Password updated successfully.');
    }

    public function avatar(Request $request, User $user): Response
    {
        $viewer = $request->user();

        abort_unless($this->canViewAvatar($viewer, $user), 403);
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        $contents = Storage::disk('local')->get($user->avatar_path);
        $mime = Storage::disk('local')->mimeType($user->avatar_path) ?: 'application/octet-stream';

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            abort(404);
        }

        return response($contents, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function canViewAvatar(User $viewer, User $target): bool
    {
        if ((int) $viewer->id === (int) $target->id) {
            return true;
        }

        $viewerTeamIds = TeamMember::where('user_id', $viewer->id)
            ->pluck('team_id')
            ->merge(Team::where('created_by', $viewer->id)->pluck('id'))
            ->unique()
            ->all();

        if ($viewerTeamIds === []) {
            return false;
        }

        $sharesMembership = TeamMember::whereIn('team_id', $viewerTeamIds)
            ->where('user_id', $target->id)
            ->exists();

        if ($sharesMembership) {
            return true;
        }

        return Team::whereIn('id', $viewerTeamIds)
            ->where('created_by', $target->id)
            ->exists();
    }

    private function deleteStoredAvatar(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }
}
