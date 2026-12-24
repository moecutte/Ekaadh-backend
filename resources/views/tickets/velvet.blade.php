@extends('layouts.app')
@section('title', __('ui.tickets'))
@section('content')
<div class="mx-auto px-4 py-6" style="max-width:452px">
    <a class="block mb-4 text-sm font-bold" href="{{ route('invitations.show', $token) }}">&larr; {{ __('ui.all_invitation_tickets') }}</a>
    @include('invitations.partials.velvet', ['guest' => $ticket->holder_name, 'entryQr' => $qrDataUri])
    <a class="block mt-4 py-3 rounded-xl text-center font-bold" style="background:#edc367;color:#03241b" href="{{ route('invitations.pdf', [$token, $ticket->ticket_code]) }}">{{ __('velvet.download') }}</a>
</div>
@endsection
