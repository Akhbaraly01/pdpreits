<?php

namespace App\Http\Controllers;

use App\Models\VolunteerApplication;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class VolunteerController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('volunteer', [
            'states' => \App\Models\State::query()->orderBy('name')->get(['id', 'name', 'code'])->all(),
            'lgas' => \App\Models\Lga::query()->orderBy('name')->get(['id', 'name', 'code', 'state_id'])->all(),
            'wards' => \App\Models\Ward::query()->orderBy('name')->get(['id', 'name', 'code', 'lga_id'])->all(),
            'prefill' => $user === null ? [] : [
                'full_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'state_id' => $user->state_id,
                'lga_id' => $user->lga_id,
                'ward_id' => $user->ward_id,
                'polling_unit_id' => $user->polling_unit_id,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:160'],
            'phone' => ['required', 'string', 'max:32'],
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'lga_id' => ['nullable', 'integer', 'exists:lgas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'motivation' => ['nullable', 'string', 'max:5000'],
            'consent' => ['required', 'accepted'],
        ]);

        if ($validated['lga_id'] ?? null) {
            $lga = \App\Models\Lga::find($validated['lga_id']);
            if ((int) $lga->state_id !== (int) $validated['state_id']) {
                return back()->withErrors(['lga_id' => 'The selected LGA does not belong to the selected state.'])->withInput();
            }
        }

        if (($validated['ward_id'] ?? null) && ($validated['lga_id'] ?? null)) {
            $ward = \App\Models\Ward::find($validated['ward_id']);
            if ((int) $ward->lga_id !== (int) $validated['lga_id']) {
                return back()->withErrors(['ward_id' => 'The selected ward does not belong to the selected LGA.'])->withInput();
            }
        }

        if (($validated['polling_unit_id'] ?? null) && ($validated['ward_id'] ?? null)) {
            $unit = \App\Models\PollingUnit::find($validated['polling_unit_id']);
            if ((int) $unit->ward_id !== (int) $validated['ward_id']) {
                return back()->withErrors(['polling_unit_id' => 'The selected polling unit does not belong to the selected ward.'])->withInput();
            }
        }

        $application = VolunteerApplication::create([
            'user_id' => $request->user()?->id,
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'state_id' => $validated['state_id'],
            'lga_id' => $validated['lga_id'] ?? null,
            'ward_id' => $validated['ward_id'] ?? null,
            'polling_unit_id' => $validated['polling_unit_id'] ?? null,
            'motivation' => $validated['motivation'] ?? null,
            'status' => 'pending',
            'consent_at' => now(),
            'ip_hash' => Hash::make($request->ip() ?? ''),
        ]);

        AuditLogger::record('volunteer.application_submitted', $application, null, [
            'email' => $validated['email'],
            'state_id' => $validated['state_id'],
        ], $request->user()?->id);

        return redirect()->route('volunteer.create')->with('success', 'Application received. We will review it and contact you about volunteer placement.');
    }
}
