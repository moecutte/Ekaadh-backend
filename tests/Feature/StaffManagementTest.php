<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\OrganizerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_staff_and_assign_events(): void
    {
        [$admin, $organizer, $event] = $this->seedActors();

        $this->actingAs($admin)
            ->post(route('admin.staff.store'), [
                'name' => 'Gate One',
                'email' => 'gate1@ekaadh.test',
                'phone' => '0631111222',
                'password' => 'password1',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect();

        $staff = User::query()->where('email', 'gate1@ekaadh.test')->first();
        $this->assertNotNull($staff);
        $this->assertSame(User::ROLE_STAFF, $staff->role);
        $this->assertSame('+252631111222', $staff->phone);
        $this->assertSame($admin->id, $staff->managed_by_user_id);
        $this->assertTrue($staff->assignedEvents()->where('events.id', $event->id)->exists());

        $this->actingAs($admin)
            ->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Gate One', false);
    }

    public function test_organizer_can_manage_own_staff_and_only_own_events(): void
    {
        [$admin, $organizer, $event] = $this->seedActors();
        $otherEvent = $this->makeEvent($this->makeOrganizer('other-org@ekaadh.test')->organizerProfile, 'Other Night', 'other-night');

        $this->actingAs($organizer)
            ->post(route('organizer.staff.store'), [
                'name' => 'Org Staff',
                'email' => 'orgstaff@ekaadh.test',
                'password' => 'password1',
                'event_ids' => [$event->id, $otherEvent->id],
            ])
            ->assertRedirect();

        $staff = User::query()->where('email', 'orgstaff@ekaadh.test')->first();
        $this->assertTrue($staff->assignedEvents()->where('events.id', $event->id)->exists());
        $this->assertFalse($staff->assignedEvents()->where('events.id', $otherEvent->id)->exists());

        $this->actingAs($organizer)
            ->get(route('organizer.staff.index'))
            ->assertOk()
            ->assertSee('Org Staff', false);
    }

    public function test_staff_check_in_is_limited_to_assigned_events(): void
    {
        [$admin, $organizer, $assigned] = $this->seedActors();
        $hidden = $this->makeEvent($organizer->organizerProfile, 'Hidden Night', 'hidden-night');

        $staff = User::factory()->create([
            'email' => 'scanner@ekaadh.test',
            'role' => User::ROLE_STAFF,
            'password' => 'password',
        ]);
        $staff->assignedEvents()->sync([$assigned->id]);

        $token = $staff->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/staff/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assigned->id);

        $this->withToken($token)
            ->getJson('/api/v1/staff/events/'.$hidden->id.'/stats')
            ->assertForbidden();

        $this->withToken($token)
            ->postJson('/api/v1/staff/check-in', [
                'payload' => 'not-a-real-ticket',
                'event_id' => $hidden->id,
            ])
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/v1/staff/events/'.$assigned->id.'/stats')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/staff/events')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_organizer_cannot_edit_admin_staff_identity(): void
    {
        [$admin, $organizer, $event] = $this->seedActors();

        $staff = User::factory()->create([
            'name' => 'Shared Staff',
            'email' => 'shared@ekaadh.test',
            'role' => User::ROLE_STAFF,
            'managed_by_user_id' => $admin->id,
        ]);
        $staff->assignedEvents()->sync([$event->id]);

        $this->actingAs($organizer)
            ->put(route('organizer.staff.update', $staff), [
                'name' => 'Hacked Name',
                'email' => 'hacked@ekaadh.test',
                'password' => 'password1',
                'event_ids' => [$event->id],
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertSame('Shared Staff', $staff->name);
        $this->assertSame('shared@ekaadh.test', $staff->email);

        $this->actingAs($organizer)
            ->post(route('organizer.staff.toggle', $staff))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: User, 2: Event}
     */
    private function seedActors(): array
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-staff@ekaadh.test',
        ]);
        $organizer = $this->makeOrganizer('organizer-staff@ekaadh.test');
        $event = $this->makeEvent($organizer->organizerProfile, 'Assigned Night', 'assigned-night');

        return [$admin, $organizer, $event];
    }

    private function makeOrganizer(string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'role' => User::ROLE_ORGANIZER,
        ]);

        OrganizerProfile::query()->create([
            'user_id' => $user->id,
            'business_name' => 'Test Org '.$user->id,
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);

        return $user->fresh('organizerProfile');
    }

    private function makeEvent(OrganizerProfile $profile, string $title, string $slug): Event
    {
        return Event::query()->create([
            'organizer_id' => $profile->id,
            'title' => $title,
            'slug' => $slug,
            'venue' => 'Hall',
            'city' => 'Hargeisa',
            'event_date' => now()->toDateString(),
            'status' => 'published',
        ]);
    }
}
