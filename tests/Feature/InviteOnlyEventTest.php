<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\OrganizerProfile;
use App\Models\TicketType;
use App\Models\User;
use App\Services\InvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InviteOnlyEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_invite_only_event_stays_off_the_public_site(): void
    {
        $event = $this->makeEvent('Invite Only Night', 'invite-only-night', Event::STATUS_INVITE_ONLY);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Invite Only Night', false);

        $this->get(route('events.show', $event->slug))
            ->assertNotFound();
    }

    public function test_invite_only_event_can_send_private_invitations(): void
    {
        $event = $this->makeEvent('Invite Only Night', 'invite-only-night', Event::STATUS_INVITE_ONLY);
        $type = $event->ticketTypes()->first();

        $result = app(InvitationService::class)->issueAndSend($event, [[
            'name' => 'Guest One',
            'phone' => '0634111222',
            'quantity' => 1,
            'ticket_type_id' => $type->id,
        ]], 'whatsapp');

        $this->assertSame(1, $result['created']);
        $this->assertSame('+252634111222', $result['invitations']->first()->guest_phone);
    }

    public function test_draft_event_cannot_send_invitations(): void
    {
        $event = $this->makeEvent('Draft Night', 'draft-night', Event::STATUS_DRAFT);
        $type = $event->ticketTypes()->first();

        $this->expectException(ValidationException::class);

        app(InvitationService::class)->issueAndSend($event, [[
            'name' => 'Guest One',
            'phone' => '0634111222',
            'quantity' => 1,
            'ticket_type_id' => $type->id,
        ]], 'whatsapp');
    }

    public function test_organizer_can_save_an_event_as_invite_only(): void
    {
        $organizer = $this->makeOrganizer();
        $public = Category::query()->firstOrCreate(
            ['slug' => Category::SLUG_PUBLIC],
            ['name' => 'Public', 'is_active' => true]
        );
        Category::query()->firstOrCreate(
            ['name' => 'Music'],
            ['parent_id' => $public->id, 'slug' => 'music', 'is_active' => true]
        );
        City::query()->firstOrCreate(
            ['name' => 'Hargeisa'],
            ['is_active' => true]
        );

        $this->actingAs($organizer)
            ->post(route('organizer.events.store'), [
                'action' => 'invite_only',
                'title' => 'Closed Guest List',
                'description' => 'Private guest list only',
                'category' => 'Music',
                'venue' => 'Hall',
                'city' => 'Hargeisa',
                'event_date' => now()->addDays(10)->toDateString(),
                'event_time' => '19:00',
                'pricing_type' => 'paid',
                'tickets' => [[
                    'name' => 'General Admission',
                    'price' => 10,
                    'quantity_available' => 50,
                    'max_per_order' => 5,
                ]],
            ])
            ->assertRedirect(route('organizer.events.index'));

        $this->assertDatabaseHas('events', [
            'title' => 'Closed Guest List',
            'status' => Event::STATUS_INVITE_ONLY,
        ]);
    }

    private function makeOrganizer(): User
    {
        $user = User::factory()->create([
            'email' => 'invite-org@ekaadh.test',
            'role' => User::ROLE_ORGANIZER,
            'status' => 'active',
        ]);

        OrganizerProfile::query()->create([
            'user_id' => $user->id,
            'business_name' => 'Invite Org',
            'approval_status' => 'approved',
            'approved_at' => now(),
            'can_publish_without_review' => true,
        ]);

        return $user->fresh('organizerProfile');
    }

    private function makeEvent(string $title, string $slug, string $status): Event
    {
        $organizer = $this->makeOrganizer();
        $event = Event::query()->create([
            'organizer_id' => $organizer->organizerProfile->id,
            'title' => $title,
            'slug' => $slug,
            'description' => $title,
            'category' => 'Music',
            'venue' => 'Hall',
            'city' => 'Hargeisa',
            'event_date' => now()->addDays(5)->toDateString(),
            'event_time' => '19:00',
            'pricing_type' => 'paid',
            'is_private' => false,
            'status' => $status,
        ]);

        TicketType::query()->create([
            'event_id' => $event->id,
            'name' => 'General Admission',
            'price' => 10,
            'quantity_available' => 40,
            'quantity_sold' => 0,
            'max_per_order' => 5,
        ]);

        return $event->fresh('ticketTypes');
    }
}
