<?php

namespace App\Http\Controllers;

use App\Enums\DonationStatus;
use App\Models\Donation;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Funding pledges (REQ-FUND-01/02). This records a pledge of support
 * only: no payment is taken on this site and no money moves without a
 * licensed provider and reconciliation, so every record stays
 * "pledged" (paid_at null) until an administrator reconciles it.
 */
class DonationController extends Controller
{
    public function create(): Response
    {
        $recent = Donation::query()
            ->whereIn('status', [DonationStatus::Pledged->value, DonationStatus::Paid->value])
            ->latest('created_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Donation $donation) => [
                'reference' => $donation->reference,
                'donor_name' => $donation->is_anonymous ? 'Anonymous' : ($donation->donor_name ?? 'Anonymous'),
                'amount_kobo' => $donation->amount_kobo,
                'currency' => $donation->currency,
                'status' => $donation->status->value,
                'created_at' => $donation->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('donate', [
            'recentPledges' => $recent,
            'totals' => [
                'pledged_count' => Donation::query()->where('status', DonationStatus::Pledged->value)->count(),
                'pledged_kobo' => (int) Donation::query()->where('status', DonationStatus::Pledged->value)->sum('amount_kobo'),
                'paid_count' => Donation::query()->where('status', DonationStatus::Paid->value)->count(),
                'paid_kobo' => (int) Donation::query()->where('status', DonationStatus::Paid->value)->sum('amount_kobo'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'donor_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'amount_naira' => ['required', 'numeric', 'min:100', 'max:10000000'],
            'method' => ['nullable', 'string', 'in:bank_transfer,card,cash'],
            'is_anonymous' => ['nullable', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $anonymous = (bool) ($validated['is_anonymous'] ?? false);

        if (! $anonymous && blank($validated['donor_name'] ?? null)) {
            throw ValidationException::withMessages([
                'donor_name' => 'Give your name, or tick anonymous.',
            ]);
        }

        $reference = $this->uniqueReference();

        $donation = Donation::create([
            'reference' => $reference,
            'donor_name' => $anonymous ? null : trim((string) $validated['donor_name']),
            'email' => $validated['email'],
            'amount_kobo' => (int) round(((float) $validated['amount_naira']) * 100),
            'currency' => 'NGN',
            'status' => DonationStatus::Pledged->value,
            'method' => $validated['method'] ?? 'bank_transfer',
            'is_anonymous' => $anonymous,
            'message' => $validated['message'] ?? null,
            'paid_at' => null,
        ]);

        // Audit metadata only: reference and amount, never contact details.
        AuditLogger::record(
            'donation.pledged',
            $donation,
            null,
            [
                'reference' => $donation->reference,
                'amount_kobo' => $donation->amount_kobo,
                'currency' => $donation->currency,
                'is_anonymous' => $donation->is_anonymous,
            ],
            $request->user()?->id,
        );

        return redirect()
            ->route('donate.create')
            ->with('success', "Pledge {$reference} recorded — thank you. No payment has been taken; our team will contact you to complete it securely.");
    }

    private function uniqueReference(): string
    {
        do {
            $reference = 'DON-'.Str::upper(Str::random(10));
        } while (Donation::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
