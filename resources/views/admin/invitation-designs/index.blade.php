@extends('layouts.admin')
@section('title', 'Invitation Designs')
@section('heading', 'Invitation Designs')

@section('content')
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-mute max-w-xl">Studio drafts and published invitation designs. Open a card to edit the canvas, then publish when it is ready.</p>
    <a href="{{ route('admin.invitation-designs.studio.index', ['new' => 1]) }}" class="px-4 py-2.5 rounded-xl bg-brand text-white text-sm font-bold">New design</a>
</div>

<form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-5">
    <div class="flex flex-wrap gap-3">
        <input name="q" value="{{ request('q') }}" placeholder="Search designs…" class="flex-1 min-w-[180px] rounded-xl border border-slate-200 px-4 py-2.5 text-sm">
        <select name="audience" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
            <option value="">All types</option>
            <option value="private_invitation" @selected(request('audience')==='private_invitation')>Private invitations</option>
            <option value="public_event" @selected(request('audience')==='public_event')>Public events</option>
        </select>
        <select name="category" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
            <option value="">All categories</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" @selected((string) request('category') === (string) $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
            <option value="">Current designs</option>
            <option value="live" @selected(in_array(request('status'), ['live', 'active'], true))>Live</option>
            <option value="draft" @selected(request('status')==='draft')>Drafts</option>
            <option value="inactive" @selected(request('status')==='inactive')>Inactive</option>
            <option value="archived" @selected(request('status')==='archived')>Archived</option>
        </select>
        <button class="px-4 py-2.5 rounded-xl bg-brand text-white text-sm font-bold">Filter</button>
    </div>
</form>

@if($designs->isEmpty())
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm px-4 py-10 text-center text-mute text-sm">
        No invitation designs match these filters. Click <strong>New design</strong> to open the studio.
    </div>
@else
    <div class="grid gap-[18px]" style="grid-template-columns:repeat(auto-fill,minmax(245px,1fr))">
        @foreach($designs as $row)
            <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 flex flex-col gap-3">
                <div class="rounded-[10px] bg-[#eef0fc] grid place-items-center overflow-hidden" style="height:225px">
                    @if($row['thumb'])
                        <img src="{{ $row['thumb'] }}" alt="" class="max-w-full object-contain" style="height:200px;filter:drop-shadow(0 4px 5px #10204430)">
                    @elseif($row['preview_url'])
                        <div style="position:relative;height:225px;width:150px;overflow:hidden">
                            <iframe src="{{ $row['preview_url'] }}?compact=1" title="{{ $row['name'] }}" loading="lazy" style="position:absolute;top:0;left:50%;width:420px;height:640px;border:0;pointer-events:none;background:transparent;transform:translateX(-50%) scale(.34);transform-origin:top center"></iframe>
                        </div>
                    @else
                        <div style="width:142px;height:200px;border-radius:6px;background: {{ $row['card_bg'] }};"></div>
                    @endif
                </div>
                <div class="flex items-start gap-2">
                    <h2 class="flex-1 min-w-0 font-extrabold text-[15px] leading-snug">{{ $row['name'] }}</h2>
                    <span class="shrink-0 text-[11px] font-extrabold px-2 py-1 rounded-full {{ $row['status'] === 'live' ? 'bg-emerald-50 text-emerald-700' : ($row['status'] === 'draft' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-mute') }}">
                        {{ $row['status_label'] }}
                    </span>
                </div>
                <p class="text-xs text-mute">
                    {{ $row['category'] }}
                    @if($row['is_default'])
                        · <span class="text-brand font-bold">default</span>
                    @endif
                    @if($row['events_count'])
                        · {{ $row['events_count'] }} {{ \Illuminate\Support\Str::plural('event', $row['events_count']) }}
                    @endif
                </p>
                <div class="flex flex-wrap gap-1.5 mt-auto">
                    @if($row['restore_url'])
                        <form method="POST" action="{{ $row['restore_url'] }}">@csrf
                            <button class="px-2.5 py-1.5 rounded-lg bg-brand text-white text-xs font-bold">Restore draft</button>
                        </form>
                    @elseif($row['edit_url'])
                        <a href="{{ $row['edit_url'] }}" class="px-2.5 py-1.5 rounded-lg bg-brand text-white text-xs font-bold">Edit design</a>
                    @endif
                    @if($row['preview_url'])
                        <a href="{{ $row['preview_url'] }}" target="_blank" class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-mute">Preview</a>
                    @endif
                    @if($row['can_toggle'])
                        <form method="POST" action="{{ $row['toggle_url'] }}">@csrf
                            <button class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-mute">{{ $row['is_active'] ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                    @endif
                    @if($row['archive_url'])
                        <form method="POST" action="{{ $row['archive_url'] }}" onsubmit="return confirm('Archive this studio design? Its live version will be deactivated.')">
                            @csrf
                            <button class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-mute">Archive</button>
                        </form>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
    <div class="mt-5 bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        @include('admin.partials.pager', ['paginator' => $designs])
    </div>
@endif
@endsection
