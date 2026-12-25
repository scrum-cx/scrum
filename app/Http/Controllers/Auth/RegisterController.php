<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate(
            [
                'account_type' => ['required', 'in:manager,member'],
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique('users')->where(
                        fn ($query) => $query->where('account_type', $request->input('account_type'))
                    ),
                ],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ],
            [
                'email.unique' => 'An account with this email already exists for the selected account type.',
            ]
        );

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'account_type' => $validated['account_type'],
            'password' => $validated['password'],
        ]);

        return redirect()
            ->route('login')
            ->with('status', 'Account created successfully. Please log in.')
            ->with('prefill_email', $user->email)
            ->with('prefill_account_type', $user->account_type);
    }
}
