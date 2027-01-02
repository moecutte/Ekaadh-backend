@extends('layouts.admin')
@section('title', 'Invitation designer')
@section('heading', 'Invitation Designs')
@section('content')
<link rel="stylesheet" href="{{asset('studio.css')}}">
{!! \App\Support\StudioTypography::css(\App\Support\StudioTypography::allFaces()) !!}
@php
    $sampleEvent = (new \App\Models\Event)->forceFill([
        'title'=>'Public Event','venue'=>'Grand Hall','event_date'=>'2027-06-18','event_time'=>'18:00',
    ]);
    $sampleTicket = (new \App\Models\Ticket)->forceFill([
        'holder_name'=>'Guest Name','ticket_type_name'=>'General','status'=>'valid','ticket_code'=>'EKD-PREVIEW',
    ])->setRelation('event', $sampleEvent);
@endphp
<template id="classic-pass-preview">
    <style>*{box-sizing:border-box}body,h2{margin:0}body{background:transparent}</style>
    @include('tickets.templates.public', ['ticket'=>$sampleTicket,'showQr'=>true,'qrImage'=>\App\Support\QrPng::dataUri('DEMO-ONLY',320)])
</template>
<div id="studio" data-base="{{ route('admin.invitation-designs.studio.index') }}" data-token="{{csrf_token()}}" data-demo="{{asset('images/velvet-demo.png')}}" data-cover="{{ asset('images/hero-mock-concert.webp') }}" data-logo="{{ asset('images/ekaadh-logo-white.png') }}"
     data-type="{{json_encode(\App\Support\StudioTypography::client())}}" data-categories="{{json_encode($categories)}}" data-items="{{json_encode($items)}}"
     data-legacy="{{route('admin.invitation-designs.index')}}" data-qr="{{\App\Support\QrPng::dataUri('EKAADH-STUDIO-DEMO-ONLY',320)}}">
    <div id="st-view"><div class="scroll"><p class="note">Opening the designer…</p></div></div>
    <div id="st-toast" role="status" hidden></div>
    <dialog id="st-dialog"></dialog>
</div>
<script defer src="{{asset('studio-starters.js')}}"></script>
<script defer src="{{asset('studio.js')}}?v={{ filemtime(public_path('studio.js')) }}"></script>
@endsection

