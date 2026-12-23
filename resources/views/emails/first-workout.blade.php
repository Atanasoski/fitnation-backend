@extends('emails.layout')

@php($partnerName = $user->partner?->name ?? config('app.name'))

@section('title', $subject)

@section('header', $partnerName)

@section('content')
    <p class="greeting">{{ $user->greeting() }}</p>

    <div class="message">
        <p>{{ $lead }}</p>
        <div class="secondary-info">
            <p style="margin: 0; font-size: 14px;"><strong>{{ $workout }}</strong><br>{{ $contents }}</p>
        </div>
        <p>{{ $follow }}</p>
    </div>

    <div style="text-align: center;">
        <a href="{{ $appUrl }}" class="cta-button" style="color: #ffffff !important;">
            {{ $button }}
        </a>
    </div>

    <p style="margin-top: 30px; color: #6b7280; font-size: 14px; text-align: center;">
        <a href="{{ $unsubscribeUrl }}" style="color: #6b7280;">{{ $unsubscribe }}</a>
    </p>
@endsection
