<?php

namespace App\Http\Controllers\Evidence;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evidence\StoreEvidenceRequest;
use App\Models\EvidenceFile;
use App\Models\ResultSubmission;
use App\Enums\SubmissionStatus;
use App\Support\AgentScope;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class EvidenceUploadController extends Controller
{
    public function create(Request $request): Response
    {
        $submissions = ResultSubmission::query()
            ->where('submitted_by', $request->user()->id)
            ->whereIn('status', ['pending', 'under_review'])
            ->with(['election:id,name,slug', 'pollingUnit:id,name,code'])
            ->latest('reported_at')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'reference' => $s->reference,
                'election' => $s->election?->name,
                'polling_unit' => $s->pollingUnit?->name,
                'polling_unit_code' => $s->pollingUnit?->code,
                'status' => $s->status->value,
            ]);

        return Inertia::render('evidence/upload', [
            'submissions' => $submissions,
        ]);
    }

    public function store(StoreEvidenceRequest $request): RedirectResponse
    {
        $submission = ResultSubmission::query()->where('id', $request->input('submission_id'))
            ->where('submitted_by', $request->user()->id)
            ->firstOrFail();

        $uploadedFile = $request->file('file');
        $originalName = $uploadedFile->getClientOriginalName();
        $mimeType = $uploadedFile->getMimeType();
        $size = $uploadedFile->getSize();

        $extension = match ($mimeType) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw ValidationException::withMessages([
                'file' => 'Only PDF, JPEG, PNG or WebP files may be uploaded.',
            ]),
        };

        // Compute SHA-256 checksum
        $sha256 = hash_file('sha256', $uploadedFile->getRealPath());

        // Store on the private disk; the controller is the only access path.
        $storedPath = 'evidence/'.$submission->reference.'/'.Str::uuid().'.'.$extension;

        $disk = Storage::disk('local');
        $disk->put($storedPath, file_get_contents($uploadedFile->getRealPath()));

        $evidenceFile = EvidenceFile::query()->create([
            'submission_id' => $submission->id,
            'uploaded_by' => $request->user()->id,
            'disk' => 'local',
            'path' => $storedPath,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => $size,
            'sha256' => $sha256,
            'gps_latitude' => $request->input('gps_latitude'),
            'gps_longitude' => $request->input('gps_longitude'),
            'captured_at' => $request->input('captured_at') ? now()->parse($request->input('captured_at')) : now(),
            'is_public' => (bool) $request->input('is_public', false),
        ]);

        AuditLogger::record(
            'evidence.uploaded',
            $evidenceFile,
            null,
            [
                'submission_id' => $submission->id,
                'submission_reference' => $submission->reference,
                'file_name' => $originalName,
                'sha256' => $sha256,
                'size' => $size,
                'mime_type' => $mimeType,
            ],
            $request->user()->id,
        );

        // An assigned agent attaching the signed EC8A auto-verifies the
        // submission: counting/compilation picks it up immediately.
        $autoVerified = false;
        if (
            in_array($submission->status, [SubmissionStatus::Pending, SubmissionStatus::UnderReview], true)
            && $submission->pollingUnit !== null
            && AgentScope::isAssignedAgent($request->user(), $submission->pollingUnit)
        ) {
            $submission->update(['status' => SubmissionStatus::Verified]);
            $submission->results()->update(['verification_status' => 'verified']);
            $autoVerified = true;

            AuditLogger::record(
                'submission.auto_verified',
                $submission,
                ['status' => 'pending'],
                ['status' => 'verified', 'evidence_file_id' => $evidenceFile->id],
                $request->user()->id,
            );
        }

        return redirect()
            ->route('submission.show', $submission)
            ->with('success', $autoVerified
                ? "Evidence file {$originalName} uploaded. Your submission has been automatically verified and counting has begun."
                : "Evidence file {$originalName} uploaded successfully.");
    }

    public function show(EvidenceFile $evidenceFile): SymfonyResponse
    {
        $evidenceFile->load('submission');

        // Only the submitter or a verifier whose placement covers the
        // submission can download (national verifiers see everything).
        $user = auth()->user();
        $canAccess = $evidenceFile->submission->submitted_by === $user->id
            || ($user->canVerify() && AgentScope::scopeSubmissions(
                ResultSubmission::query()->whereKey($evidenceFile->submission_id),
                $user
            )->exists());

        if (! $canAccess) {
            abort(403);
        }

        $disk = Storage::disk($evidenceFile->disk);
        if (! $disk->exists($evidenceFile->path)) {
            abort(404);
        }

        return response()->download(
            $disk->path($evidenceFile->path),
            $evidenceFile->original_name,
            [
                'Content-Type' => $evidenceFile->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'",
            ]
        );
    }

    public function destroy(EvidenceFile $evidenceFile, Request $request): RedirectResponse
    {
        $evidenceFile->load('submission');

        $user = $request->user();
        if ($evidenceFile->submission->submitted_by !== $user->id) {
            abort(403);
        }

        if ($evidenceFile->submission->status !== 'pending') {
            return back()->with('error', 'Cannot delete evidence from a submission that is no longer pending.');
        }

        $disk = Storage::disk($evidenceFile->disk);
        if ($disk->exists($evidenceFile->path)) {
            $disk->delete($evidenceFile->path);
        }

        AuditLogger::record(
            'evidence.deleted',
            $evidenceFile,
            [
                'file_name' => $evidenceFile->original_name,
                'sha256' => $evidenceFile->sha256,
            ],
            null,
            $user->id,
        );

        $evidenceFile->delete();

        return back()->with('success', 'Evidence file deleted.');
    }
}
