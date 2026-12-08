<?php

namespace Tests\Feature;

use App\Models\EvidenceFile;
use App\Models\ResultSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_present_on_public_pages(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
        $response->assertHeader('Content-Security-Policy');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_header_is_only_sent_over_https(): void
    {
        $response = $this->get('https://localhost/');

        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_evidence_upload_rejects_executable_and_svg_files(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => $user->id]);

        foreach ([
            UploadedFile::fake()->create('malicious.php', 10, 'application/x-php'),
            UploadedFile::fake()->create('payload.svg', 10, 'image/svg+xml'),
            UploadedFile::fake()->create('page.html', 10, 'text/html'),
        ] as $file) {
            $this->actingAs($user)
                ->post('/evidence', [
                    'submission_id' => $submission->id,
                    'file' => $file,
                ])
                ->assertSessionHasErrors('file');
        }

        $this->assertDatabaseCount('evidence_files', 0);
    }

    public function test_evidence_upload_accepts_pdf_and_stores_it_on_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => $user->id]);

        $response = $this->actingAs($user)->post('/evidence', [
            'submission_id' => $submission->id,
            'file' => UploadedFile::fake()->create('form-ec8a.pdf', 120, 'application/pdf'),
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('submission.show', $submission));

        $evidence = EvidenceFile::query()->sole();
        $this->assertSame('local', $evidence->disk);
        $this->assertStringEndsWith('.pdf', $evidence->path);
        Storage::disk('local')->assertExists($evidence->path);
        Storage::disk('public')->assertMissing($evidence->path);
    }

    public function test_evidence_download_is_restricted_to_the_uploader_or_verifier(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $verifier = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => $owner->id]);

        Storage::disk('local')->put('evidence/TEST/scan.pdf', 'evidence-bytes');

        $evidence = EvidenceFile::query()->create([
            'submission_id' => $submission->id,
            'uploaded_by' => $owner->id,
            'disk' => 'local',
            'path' => 'evidence/TEST/scan.pdf',
            'original_name' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'size' => 14,
            'sha256' => hash('sha256', 'evidence-bytes'),
            'captured_at' => now(),
            'is_public' => false,
        ]);

        $this->actingAs($other)->get(route('evidence.show', $evidence))->assertForbidden();
        $this->actingAs($owner)->get(route('evidence.show', $evidence))->assertOk();
        $this->actingAs($verifier)->get(route('evidence.show', $evidence))->assertOk();
    }

    public function test_cross_origin_api_requests_are_not_allowed_by_default(): void
    {
        $response = $this->withHeaders(['Origin' => 'https://evil.example'])->get('/api/states');

        $response->assertOk();
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_admin_management_pages_render(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/admin/dashboard', '/admin/users', '/admin/parties', '/admin/elections', '/admin/audit-logs'] as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }
}
