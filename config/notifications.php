<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    |
    | Off, the Expo channel logs what it would have sent and sends nothing.
    | Scheduled work still runs so it can be observed. Keep this false on every
    | host that is not production: all build profiles share one Expo project.
    |
    */

    'enabled' => env('NOTIFICATIONS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Expo Push Service
    |--------------------------------------------------------------------------
    |
    | The relay every push goes through. The access token is the project's
    | push-security token from expo.dev; with it set there, requests without it
    | are refused, so only this server can push to the app's tokens.
    |
    */

    'expo' => [
        'access_token' => env('EXPO_ACCESS_TOKEN'),
        'send_url' => 'https://exp.host/--/api/v2/push/send',
        'receipts_url' => 'https://exp.host/--/api/v2/push/getReceipts',
    ],

    /*
    |--------------------------------------------------------------------------
    | Which Devices to push to
    |--------------------------------------------------------------------------
    |
    | Devices register the EAS build profile they were built with. Set this to
    | 'production' in production so a phone running a development build never
    | receives a production notification; leave it null elsewhere.
    |
    */

    'only_build_profile' => env('NOTIFICATIONS_BUILD_PROFILE'),

    /*
    |--------------------------------------------------------------------------
    | Timezone fallback
    |--------------------------------------------------------------------------
    |
    | The timezone a Device is assumed to be in when it never reported one.
    | Anything the domain schedules "at a local time" falls back to this.
    |
    */

    'default_timezone' => 'Europe/Skopje',

    /*
    |--------------------------------------------------------------------------
    | Inactivity Nudge
    |--------------------------------------------------------------------------
    |
    | Days of inactivity at which a nudge is sent, and the Device-local hour to
    | send it. Consumed by App\Services\Notifications\Inactivity.
    |
    */

    'inactivity' => [
        'ladder' => [3, 7, 14],
        'local_hour' => 18,
    ],

    /*
    |--------------------------------------------------------------------------
    | Unfinished Account nudge
    |--------------------------------------------------------------------------
    |
    | Days after registration at which an Unfinished Account is emailed, and the
    | local hour to send at — the user's Device timezone if they have one, else
    | the fallback above. Consumed by App\Services\Notifications\UnfinishedAccounts.
    |
    */

    'unfinished_account' => [
        'ladder' => [1, 3, 7],
        'local_hour' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | First Workout Nudge
    |--------------------------------------------------------------------------
    |
    | Days after finishing onboarding at which someone who has not trained yet
    | is emailed, and the local hour to send at. Days 3 and 7 are left out: the
    | Inactivity Nudge reaches their phone on those. The privacy policy lists
    | every email we send, so switch this on only once the policy that lists
    | these is live. Consumed by App\Services\Notifications\FirstWorkouts.
    |
    */

    'first_workout' => [
        'enabled' => (bool) env('FIRST_WORKOUT_EMAILS', false),
        'ladder' => [1, 4, 6],
        'local_hour' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Weekly Summary
    |--------------------------------------------------------------------------
    |
    | The local hour on Monday at which last week's summary is emailed — the
    | user's Device timezone if they have one, else the fallback above. Monday
    | itself is the domain rule (CONTEXT.md), not a setting. Consumed by
    | App\Services\Notifications\WeeklySummaries.
    |
    */

    'weekly_summary' => [
        'local_hour' => 8,
    ],

    /*
    |--------------------------------------------------------------------------
    | Where a tap lands
    |--------------------------------------------------------------------------
    |
    | Deep links the app routes on (front-end spec 0012). Phase one only ever
    | sends the dashboard.
    |
    */

    'urls' => [
        'dashboard' => 'fitnation://dashboard',
    ],

];
