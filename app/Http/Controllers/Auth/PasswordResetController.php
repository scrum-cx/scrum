<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'account_type' => ['required', 'in:manager,member'],
            'email' => ['required', 'email'],
        ]);

        $email = $validated['email'];
        $accountType = $validated['account_type'];

        $user = User::where('email', $email)
            ->where('account_type', $accountType)
            ->first();

        $flash = [
            'status' => 'If an account matches that email and account type, a password reset link has been generated.',
        ];

        if ($user) {
            $plainToken = Str::random(64);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email, 'account_type' => $accountType],
                ['token' => Hash::make($plainToken), 'created_at' => now()]
            );

            $resetUrl = route('password.reset', [
                'token' => $plainToken,
                'email' => $email,
                'account_type' => $accountType,
            ]);

            Log::info('Password reset link generated.', [
                'email' => $email,
                'account_type' => $accountType,
                'reset_url' => $resetUrl,
            ]);

            if (app()->isLocal()) {
                $flash['demo_reset_url'] = $resetUrl;
            }
        }

        return back()->with($flash);
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'account_type' => (string) $request->query('account_type', User::ROLE_MEMBER),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'account_type' => ['required', 'in:manager,member'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $validated['email'])
            ->where('account_type', $validated['account_type'])
            ->first();

        if (! $record || ! Carbon::parse($record->created_at)->addMinutes(60)->isFuture()) {
            return back()
                ->withErrors(['email' => 'This password reset link is invalid or has expired.'])
                ->onlyInput('email', 'account_type');
        }

        if (! Hash::check($validated['token'], $record->token)) {
            return back()
                ->withErrors(['email' => 'This password reset link is invalid or has expired.'])
                ->onlyInput('email', 'account_type');
        }

        $user = User::where('email', $validated['email'])
            ->where('account_type', $validated['account_type'])
            ->first();

        if (! $user) {
            return back()
                ->withErrors(['email' => 'We could not find an account with that email and account type.'])
                ->onlyInput('email', 'account_type');
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('password_reset_tokens')
            ->where('email', $validated['email'])
            ->where('account_type', $validated['account_type'])
            ->delete();

        return redirect()
            ->route('login')
            ->with('status', 'Your password has been reset. You can now log in.')
            ->with('prefill_email', $user->email)
            ->with('prefill_account_type', $user->account_type);
    }
}
