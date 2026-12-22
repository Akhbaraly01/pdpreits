<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/login', [
            'status' => session('status'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();

        if ($user->status !== UserStatus::Active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            AuditLogger::record('auth.blocked', $user, [], [
                'reason' => 'suspended',
            ], $user->id);

            throw ValidationException::withMessages([
                'email' => 'This account has been suspended. Contact support if you believe this is an error.',
            ]);
        }

        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        AuditLogger::record('auth.login', $user);

        // One landing source of truth per role (WorkspaceResolver):
        // state heads land on States, agents on the submission form,
        // everyone else in the console on the dashboard.
        $destination = app(\App\Support\WorkspaceResolver::class)->landingPathForUser($user);

        return redirect()
            ->intended($destination)
            ->with('success', 'Signed in as '.$user->name.'.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuditLogger::record('auth.logout', $request->user());

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been signed out.');
    }
}
