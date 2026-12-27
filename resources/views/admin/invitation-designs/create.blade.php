@extends('layouts.admin')
@section('title', 'New design')
@section('heading', 'New invitation design')

@section('content')
<a href="{{ route('admin.invitation-designs.index') }}" class="text-sm font-bold text-mute hover:text-brand">&larr; Designs</a>

<p class="mt-4 text-sm text-mute max-w-2xl">Choose how this design is built. Both paths land in the same catalog after you save or publish.</p>

<div class="mt-5 grid md:grid-cols-2 gap-4">
    <a href="{{ route('admin.invitation-designs.create.classic') }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 hover:border-brand/40 block">
        <div class="text-[11px] font-bold uppercase tracking-wide text-brand">Classic</div>
        <h2 class="mt-2 text-lg font-extrabold">Theme and colours</h2>
        <p class="mt-2 text-sm text-mute">Use a built-in invitation theme, set category and pricing, and optionally open the Velvet Gold layout sliders.</p>
        <span class="mt-4 inline-flex px-4 py-2 rounded-xl bg-brand text-white text-sm font-bold">Start classic design</span>
    </a>
    <a href="{{ route('admin.invitation-designs.studio.index', ['new' => 1]) }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 hover:border-brand/40 block">
        <div class="text-[11px] font-bold uppercase tracking-wide text-amber-700">Studio</div>
        <h2 class="mt-2 text-lg font-extrabold">Drag-and-drop canvas</h2>
        <p class="mt-2 text-sm text-mute">Build a custom layout with text, photo, artwork, and ticket QR. Save as a draft, then publish into the catalog.</p>
        <span class="mt-4 inline-flex px-4 py-2 rounded-xl bg-slate-900 text-white text-sm font-bold">Open studio</span>
    </a>
</div>
@endsection
