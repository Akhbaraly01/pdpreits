<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VolunteerStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\MediaCitation;
use App\Models\VolunteerApplication;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CivicAdminController extends Controller
{
    public function volunteers(Request $request): Response
    {
        $query = VolunteerApplication::query()
            ->with(['state:id,name,code', 'lga:id,name', 'ward:id,name', 'pollingUnit:id,name,code'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return Inertia::render('admin/volunteers', [
            'applications' => $query->paginate(20),
            'statuses' => array_map(
                fn (VolunteerStatus $s) => ['value' => $s->value, 'label' => ucfirst($s->value)],
                VolunteerStatus::cases(),
            ),
            'filters' => [
                'status' => $request->input('status', ''),
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    public function updateVolunteer(Request $request, VolunteerApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_column(VolunteerStatus::cases(), 'value'))],
        ]);

        $application->update(['status' => $validated['status']]);

        AuditLogger::record('volunteer.status_updated', $application, null, [
            'status' => $validated['status'],
        ], $request->user()?->id);

        return response()->json(['message' => "Application marked {$validated['status']}."]);
    }

    public function contacts(Request $request): Response
    {
        $query = ContactMessage::query()->latest();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        return Inertia::render('admin/contacts', [
            'messages' => $query->paginate(20),
            'filters' => [
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    public function updateContact(Request $request, ContactMessage $message): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:new,read,replied,closed', 'max:24'],
        ]);

        $message->update(['status' => $validated['status']]);

        AuditLogger::record('contact.status_updated', $message, null, [
            'status' => $validated['status'],
        ], $request->user()?->id);

        return response()->json(['message' => 'Message updated.']);
    }

    public function destroyContact(Request $request, ContactMessage $message): JsonResponse
    {
        AuditLogger::record('contact.deleted', $message, null, [
            'subject' => $message->subject,
        ], $request->user()?->id);

        $message->delete();

        return response()->json(['message' => 'Message deleted.']);
    }

    public function content(Request $request): Response
    {
        return Inertia::render('admin/content', [
            'faqs' => Faq::query()->orderBy('category')->orderBy('sort_order')->get()->all(),
            'media' => MediaCitation::query()->orderByDesc('published_at')->get()->all(),
        ]);
    }

    public function storeFaq(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:64'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $faq = Faq::create([
            'category' => $validated['category'],
            'question' => $validated['question'],
            'answer' => $validated['answer'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::record('content.faq_created', $faq, null, ['id' => $faq->id], $request->user()?->id);

        return response()->json(['message' => 'FAQ added.'], 201);
    }

    public function updateFaq(Request $request, Faq $faq): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:64'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $faq->update([
            'category' => $validated['category'],
            'question' => $validated['question'],
            'answer' => $validated['answer'],
            'sort_order' => $validated['sort_order'] ?? $faq->sort_order,
            'is_active' => (bool) ($validated['is_active'] ?? $faq->is_active),
        ]);

        AuditLogger::record('content.faq_updated', $faq, null, ['id' => $faq->id], $request->user()?->id);

        return response()->json(['message' => 'FAQ updated.']);
    }

    public function destroyFaq(Request $request, Faq $faq): JsonResponse
    {
        AuditLogger::record('content.faq_deleted', $faq, null, ['id' => $faq->id], $request->user()?->id);
        $faq->delete();

        return response()->json(['message' => 'FAQ deleted.']);
    }

    public function storeMedia(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'outlet' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'published_at' => ['nullable', 'date'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $media = MediaCitation::create([
            'outlet' => $validated['outlet'],
            'title' => $validated['title'],
            'url' => $validated['url'],
            'published_at' => $validated['published_at'] ?? null,
            'excerpt' => $validated['excerpt'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::record('content.media_created', $media, null, ['id' => $media->id], $request->user()?->id);

        return response()->json(['message' => 'Media citation added.'], 201);
    }

    public function updateMedia(Request $request, MediaCitation $media): JsonResponse
    {
        $validated = $request->validate([
            'outlet' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'published_at' => ['nullable', 'date'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $media->update([
            'outlet' => $validated['outlet'],
            'title' => $validated['title'],
            'url' => $validated['url'],
            'published_at' => $validated['published_at'] ?? $media->published_at,
            'excerpt' => $validated['excerpt'] ?? $media->excerpt,
            'sort_order' => $validated['sort_order'] ?? $media->sort_order,
            'is_active' => (bool) ($validated['is_active'] ?? $media->is_active),
        ]);

        AuditLogger::record('content.media_updated', $media, null, ['id' => $media->id], $request->user()?->id);

        return response()->json(['message' => 'Media citation updated.']);
    }

    public function destroyMedia(Request $request, MediaCitation $media): JsonResponse
    {
        AuditLogger::record('content.media_deleted', $media, null, ['id' => $media->id], $request->user()?->id);
        $media->delete();

        return response()->json(['message' => 'Media citation deleted.']);
    }
}
