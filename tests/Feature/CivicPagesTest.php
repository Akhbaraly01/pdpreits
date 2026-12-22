<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\Lga;
use App\Models\MediaCitation;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CivicPagesTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
    }

    public function test_privacy_terms_and_coverage_pages_render(): void
    {
        State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);

        $this->get('/privacy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('privacy'));

        $this->get('/terms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('terms'));

        $this->get('/coverage')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('coverage')
                ->has('states', 1)
                ->where('states.0.code', 'BA')
                ->has('summary.polling_units'),
            );
    }

    public function test_guest_can_submit_volunteer_application_with_valid_geography(): void
    {
        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['name' => 'Bauchi', 'code' => 'BA-02', 'state_id' => $state->id]);
        $ward = Ward::factory()->create(['name' => 'Ajingi', 'code' => 'BA-02-W1', 'lga_id' => $lga->id]);

        $this->post('/volunteer', [
            'full_name' => 'Aisha Bello',
            'email' => 'aisha@example.test',
            'phone' => '08030000001',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => null,
            'motivation' => 'I want to help verify results in my ward.',
            'consent' => true,
        ])->assertRedirect(route('volunteer.create'));

        $this->assertDatabaseHas('volunteer_applications', [
            'email' => 'aisha@example.test',
            'status' => 'pending',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
        ]);
    }

    public function test_volunteer_application_rejects_mismatched_lga(): void
    {
        $bauchi = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $kano = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $kanoLga = Lga::factory()->create(['state_id' => $kano->id]);

        $this->post('/volunteer', [
            'full_name' => 'Mismatch Test',
            'email' => 'mismatch@example.test',
            'phone' => '08030000002',
            'state_id' => $bauchi->id,
            'lga_id' => $kanoLga->id,
            'consent' => true,
        ])->assertSessionHasErrors('lga_id');

        $this->assertDatabaseMissing('volunteer_applications', ['email' => 'mismatch@example.test']);
    }

    public function test_guest_can_submit_contact_message_with_length_caps(): void
    {
        $this->post('/contact', [
            'name' => 'Questioner',
            'email' => 'q@example.test',
            'subject' => 'How are results verified?',
            'message' => 'Please explain the verification steps.',
        ])->assertRedirect(route('contact.create'));

        $this->assertDatabaseHas('contact_messages', ['subject' => 'How are results verified?', 'status' => 'new']);

        $this->post('/contact', [
            'name' => 'Too Long',
            'email' => 'long@example.test',
            'subject' => str_repeat('x', 201),
            'message' => 'hello',
        ])->assertSessionHasErrors('subject');
    }

    public function test_public_faq_page_shows_only_active_items(): void
    {
        Faq::factory()->create(['category' => 'methodology', 'question' => 'Live question?', 'answer' => 'Answer.', 'is_active' => true]);
        Faq::factory()->create(['category' => 'methodology', 'question' => 'Hidden question?', 'answer' => 'Secret.', 'is_active' => false]);
        MediaCitation::factory()->create(['outlet' => 'PDP Wire', 'title' => 'Live coverage', 'is_active' => true]);

        $this->get('/faq')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('faq')
                ->has('faqs', 1)
                ->where('faqs.0.question', 'Live question?'),
            );
    }

    public function test_admin_can_manage_volunteer_and_contact_statuses(): void
    {
        $admin = $this->superAdmin();
        $state = State::factory()->create();

        $this->post('/volunteer', [
            'full_name' => 'Volunteer One',
            'email' => 'vol@example.test',
            'phone' => '08030000003',
            'state_id' => $state->id,
            'consent' => true,
        ])->assertRedirect();

        $application = \App\Models\VolunteerApplication::query()->where('email', 'vol@example.test')->firstOrFail();

        $this->actingAs($admin)->putJson("/api/admin/civic/volunteers/{$application->id}", ['status' => 'approved'])
            ->assertOk();
        $this->assertSame('approved', $application->fresh()->status->value);

        $message = ContactMessage::factory()->create(['status' => 'new']);
        $this->actingAs($admin)->putJson("/api/admin/civic/contacts/{$message->id}", ['status' => 'replied'])
            ->assertOk();
        $this->assertSame('replied', $message->fresh()->status);

        $this->actingAs($admin)->deleteJson("/api/admin/civic/contacts/{$message->id}")->assertOk();
        $this->assertDatabaseMissing('contact_messages', ['id' => $message->id]);
    }

    public function test_admin_content_crud_creates_faq_and_media(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->postJson('/api/admin/civic/faqs', [
            'category' => 'general',
            'question' => 'New question?',
            'answer' => 'New answer.',
            'sort_order' => 5,
            'is_active' => true,
        ])->assertCreated();
        $this->assertDatabaseHas('faqs', ['question' => 'New question?']);

        $this->actingAs($admin)->postJson('/api/admin/civic/media', [
            'outlet' => 'Test Outlet',
            'title' => 'Testing coverage',
            'url' => 'https://example.test/story',
            'excerpt' => 'Excerpt.',
            'is_active' => true,
        ])->assertCreated();
        $this->assertDatabaseHas('media_citations', ['title' => 'Testing coverage']);
    }

    public function test_non_admin_without_permission_cannot_open_civic_admin_pages(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer->value, 'status' => 'active']);

        $this->actingAs($viewer)->get('/admin/volunteers')->assertForbidden();
        $this->actingAs($viewer)->get('/admin/contacts')->assertForbidden();
        $this->actingAs($viewer)->get('/admin/content')->assertForbidden();
    }
}
