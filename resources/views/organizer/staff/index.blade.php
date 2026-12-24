@extends('layouts.organizer')
@section('title', 'Staff')
@section('heading', 'Staff')

@section('content')
<p class="text-sm text-mute mb-5">Create gate staff and assign them to your events. They check in from the mobile Staff portal.</p>

<div class="grid lg:grid-cols-3 gap-5 mb-5">
    <form method="POST" action="{{ route('organizer.staff.store') }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 space-y-3">
        @csrf
        <h3 class="text-sm font-extrabold">Add staff</h3>
        @include('partials.staff-fields', ['staffUser' => null, 'events' => $events])
        @if($errors->any())
            <p class="text-xs text-red-600">{{ $errors->first() }}</p>
        @endif
        <button class="px-4 py-2.5 rounded-xl bg-brand text-white text-sm font-bold">Create staff</button>
    </form>

    <div class="lg:col-span-2 space-y-4">
        <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4">
            <div class="flex flex-wrap gap-3">
                <input name="q" value="{{ request('q') }}" placeholder="Search name, email, phone…" class="flex-1 min-w-[180px] rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-brand">
                <button class="px-4 py-2.5 rounded-xl bg-brand text-white text-sm font-bold">Filter</button>
            </div>
        </form>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden divide-y divide-slate-50">
            @forelse($staff as $member)
                @php $ownsStaff = (int) $member->managed_by_user_id === (int) auth()->id(); @endphp
                <div class="p-4" x-data="{ editing: false }">
                    <div x-show="!editing" class="flex flex-wrap items-start gap-3">
                        <div class="flex-1 min-w-[160px]">
                            <div class="font-bold">{{ $member->name }}</div>
                            <div class="text-xs text-mute">{{ $member->email }} @if($member->phone) · {{ $member->phone }} @endif</div>
                            <div class="text-[11px] text-mute mt-1">{{ $member->assigned_events_count }} of your events
                                @if($member->assignedEvents->isNotEmpty())
                                    · {{ $member->assignedEvents->pluck('title')->take(3)->implode(', ') }}
                                @endif
                                @unless($ownsStaff)
                                    · assigned by admin
                                @endunless
                            </div>
                        </div>
                        @if($member->status === 'active')
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full border bg-emerald-50 text-emerald-700 border-emerald-100">active</span>
                        @else
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full border bg-slate-50 text-mute border-slate-100">{{ $member->status }}</span>
                        @endif
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="editing = true" class="px-2.5 py-1 rounded-lg bg-slate-100 text-ink text-xs font-bold hover:bg-slate-200">{{ $ownsStaff ? 'Edit' : 'Assign' }}</button>
                            @if($ownsStaff)
                                <form method="POST" action="{{ route('organizer.staff.toggle', $member) }}">@csrf
                                    <button class="px-2.5 py-1 rounded-lg bg-slate-50 text-mute text-xs font-bold border border-slate-200">{{ $member->status === 'active' ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('organizer.staff.destroy', $member) }}" onsubmit="return confirm('{{ $ownsStaff ? 'Delete this staff account?' : 'Remove this staff from your events?' }}')">
                                @csrf @method('DELETE')
                                <button class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 text-xs font-bold">{{ $ownsStaff ? 'Delete' : 'Remove' }}</button>
                            </form>
                        </div>
                    </div>
                    <form x-cloak x-show="editing" method="POST" action="{{ route('organizer.staff.update', $member) }}" class="grid sm:grid-cols-2 gap-3">
                        @csrf
                        @method('PUT')
                        @include('partials.staff-fields', ['staffUser' => $member, 'events' => $events, 'assignmentOnly' => ! $ownsStaff])
                        <div class="sm:col-span-2 flex gap-2">
                            <button class="px-4 py-2 rounded-xl bg-brand text-white text-sm font-bold">Save</button>
                            <button type="button" @click="editing = false" class="px-4 py-2 rounded-xl border border-slate-200 text-sm font-semibold">Cancel</button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="p-6 text-sm text-mute">No staff assigned to your events yet.</p>
            @endforelse
        </div>
        <div>{{ $staff->links() }}</div>
    </div>
</div>
<style>[x-cloak]{display:none!important}</style>
@endsection
