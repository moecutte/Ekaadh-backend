@php
    $staffUser = $staffUser ?? null;
    $assignmentOnly = $assignmentOnly ?? false;
    $selected = collect(old('event_ids', $staffUser?->assignedEvents?->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id);
@endphp
@unless($assignmentOnly)
<div>
    <label class="text-[11px] font-bold uppercase text-mute block mb-1">Name</label>
    <input name="name" value="{{ old('name', $staffUser?->name) }}" required maxlength="120" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand">
</div>
<div>
    <label class="text-[11px] font-bold uppercase text-mute block mb-1">Email</label>
    <input type="email" name="email" value="{{ old('email', $staffUser?->email) }}" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand">
</div>
<div>
    <label class="text-[11px] font-bold uppercase text-mute block mb-1">Phone</label>
    <input name="phone" value="{{ old('phone', $staffUser?->phone) }}" maxlength="30" placeholder="063xxxxxxx" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand">
</div>
<div>
    <label class="text-[11px] font-bold uppercase text-mute block mb-1">{{ $staffUser ? 'New password' : 'Password' }}</label>
    <input type="password" name="password" {{ $staffUser ? '' : 'required' }} minlength="8" maxlength="72" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand" placeholder="{{ $staffUser ? 'Leave blank to keep' : 'Min. 8 characters' }}">
</div>
@endunless
<div class="sm:col-span-2">
    <label class="text-[11px] font-bold uppercase text-mute block mb-1">Assigned events</label>
    <div class="max-h-44 overflow-y-auto rounded-xl border border-slate-200 p-2 space-y-1">
        @forelse($events as $event)
            <label class="flex items-start gap-2 px-2 py-1.5 rounded-lg hover:bg-slate-50 text-sm">
                <input type="checkbox" name="event_ids[]" value="{{ $event->id }}" class="mt-0.5" @checked($selected->contains($event->id))>
                <span>
                    <span class="font-semibold">{{ $event->title }}</span>
                    <span class="block text-[11px] text-mute">{{ $event->venue ?: '—' }} · {{ $event->event_date?->format('M j, Y') ?: 'No date' }} · {{ $event->status }}{{ $event->is_private ? ' · private' : '' }}</span>
                </span>
            </label>
        @empty
            <p class="text-xs text-mute px-2 py-1">No events available to assign.</p>
        @endforelse
    </div>
</div>
