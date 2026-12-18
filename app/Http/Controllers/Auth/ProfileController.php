<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $scope = $user->hierarchy();

        return Inertia::render('profile', [
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'whatsapp_phone' => $user->whatsapp_phone,
                'role' => $user->role?->value,
                'role_label' => $user->role?->label(),
                'role_expires_at' => $user->role_expires_at?->toIso8601String(),
                'role_expired' => $user->roleHasExpired(),
                'status' => $user->status->value,
                'status_label' => $user->status->label(),
                'placement_label' => $scope->label(),
                'placement_level' => $scope->level(),
                'party' => $user->party?->only(['id', 'name', 'acronym']),
                'enrollment_status' => $user->enrollment_status?->value,
                'enrolled_at' => $user->enrolled_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($validated);

        AuditLogger::record('profile.updated', $user, null, [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ], $user->id);

        return redirect()->route('profile')->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:255', 'current_password'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::min(8)],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        Auth::logoutOtherDevices($validated['password']);

        AuditLogger::record('profile.password_changed', $user, null, [], $user->id);

        return redirect()->route('profile')->with('success', 'Password changed. Other sessions were signed out.');
    }
}
