{!! $user->greeting() !!}

{!! $lead !!}

{!! $workout !!}: {!! $contents !!}

{!! $follow !!}

{!! $button !!}: {!! $appUrl !!}

{!! $unsubscribe !!}: {!! $unsubscribeUrl !!}

{!! $user->partner?->name ?? config('app.name') !!}
Powered by {!! config('app.name') !!}
