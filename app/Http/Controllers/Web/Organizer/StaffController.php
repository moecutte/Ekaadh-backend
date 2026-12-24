<?php

namespace App\Http\Controllers\Web\Organizer;

use App\Http\Controllers\Controller;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Services\StaffManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(private StaffManager $staff) {}

    public function index(Request $request): View
    {
        $profile = $this->organizerProfile();
        $eventIds = $this->staff->assignableEvents($profile->id)->pluck('id');

        $query = User::query()
            ->where('role', User::ROLE_STAFF)
            ->where(function ($q) use ($request, $eventIds) {
                $q->where('managed_by_user_id', $request->user()->id)
                    ->orWhereHas('assignedEvents', fn ($events) => $events->whereIn('events.id', $eventIds));
            })
            ->with(['assignedEvents' => fn ($q) => $q->whereIn('events.id', $eventIds)])
            ->withCount(['assignedEvents as assigned_events_count' => fn ($q) => $q->whereIn('events.id', $eventIds)]);

        if ($search = $request->string('q')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $staff = $query->orderBy('name')->paginate(20)->withQueryString();
        $events = $this->staff->assignableEvents($profile->id);

        return view('organizer.staff.index', compact('staff', 'events'));
    }

    public function store(Request $request): RedirectResponse
    {
        $profile = $this->organizerProfile();
        $this->staff->prepare($request);
        $data = $request->validate($this->staff->rules());
        $allowed = $this->staff->assignableEvents($profile->id)->pluck('id')->all();
        $this->staff->create($data, $request->user(), $allowed);

        return back()->with('success', 'Staff account created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaff($request, $user);
        $profile = $this->organizerProfile();
        $allowed = $this->staff->assignableEvents($profile->id)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($user->managed_by_user_id !== $request->user()->id) {
            $data = $request->validate([
                'event_ids' => ['nullable', 'array'],
                'event_ids.*' => ['integer', 'exists:events,id'],
            ]);
            $this->staff->syncScopedEvents($user, $data['event_ids'] ?? [], $allowed);

            return back()->with('success', 'Staff assignments updated.');
        }

        $this->staff->prepare($request);
        $data = $request->validate($this->staff->rules($user, false));
        $this->staff->update($user, $data, $allowed);

        return back()->with('success', 'Staff account updated.');
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaff($request, $user);
        abort_unless($user->managed_by_user_id === $request->user()->id, 403);

        $user->update([
            'status' => $user->status === 'active' ? 'inactive' : 'active',
        ]);

        return back()->with('success', $user->status === 'active' ? 'Staff activated.' : 'Staff deactivated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaff($request, $user);

        if ($user->managed_by_user_id !== $request->user()->id) {
            $allowed = $this->staff->assignableEvents($this->organizerProfile()->id)->pluck('id');
            $user->assignedEvents()->detach($allowed);

            return back()->with('success', 'Staff removed from your events.');
        }

        $user->assignedEvents()->detach();
        $user->delete();

        return back()->with('success', 'Staff account deleted.');
    }

    private function organizerProfile(): OrganizerProfile
    {
        $profile = auth()->user()?->organizerProfile;
        abort_unless($profile, 403);

        return $profile;
    }

    private function authorizeStaff(Request $request, User $user): void
    {
        abort_unless($user->isStaff(), 404);

        $eventIds = $this->staff->assignableEvents($this->organizerProfile()->id)->pluck('id');
        $owns = $user->managed_by_user_id === $request->user()->id;
        $assigned = $user->assignedEvents()->whereIn('events.id', $eventIds)->exists();

        abort_unless($owns || $assigned, 403);
    }
}
