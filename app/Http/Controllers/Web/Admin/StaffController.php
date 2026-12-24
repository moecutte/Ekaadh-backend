<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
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
        $query = User::query()
            ->where('role', User::ROLE_STAFF)
            ->with(['assignedEvents:id,title', 'managedBy:id,name'])
            ->withCount('assignedEvents');

        if ($search = $request->string('q')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $staff = $query->orderBy('name')->paginate(20)->withQueryString();
        $events = $this->staff->assignableEvents();

        return view('admin.staff.index', compact('staff', 'events'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->staff->prepare($request);
        $data = $request->validate($this->staff->rules());
        $allowed = $this->staff->assignableEvents()->pluck('id')->all();
        $this->staff->create($data, $request->user(), $allowed);

        return back()->with('success', 'Staff account created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $this->staff->prepare($request);
        $data = $request->validate($this->staff->rules($user, false));
        $allowed = $this->staff->assignableEvents()->pluck('id')->all();
        $this->staff->update($user, $data, $allowed);

        return back()->with('success', 'Staff account updated.');
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $user->update([
            'status' => $user->status === 'active' ? 'inactive' : 'active',
        ]);

        return back()->with('success', $user->status === 'active' ? 'Staff activated.' : 'Staff deactivated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $user->assignedEvents()->detach();
        $user->delete();

        return back()->with('success', 'Staff account deleted.');
    }
}
