<?php

return [

    /*
    |--------------------------------------------------------------------------
    | House Partner
    |--------------------------------------------------------------------------
    |
    | The partner that is Fit Nation itself. Everyone who joins without a gym
    | belongs to it: social sign-in without (or with an inactive) partner.
    | Admin and partner-admin accounts are the only ones with no partner.
    |
    */

    'house_partner_id' => (int) env('HOUSE_PARTNER_ID', 1),

    /*
    |--------------------------------------------------------------------------
    | Join Prompt
    |--------------------------------------------------------------------------
    |
    | The offer to join a nearby gym, for customers without one. Off, nobody
    | is asked for their location and no gym is offered, whatever the partner's
    | own switch says. It works on every app version, because an app offers it
    | only to a user it reads `is_house: true` on. App 1.0.16 and later don't
    | have the Join Prompt at all, so switching this on reaches older apps only.
    |
    */

    'join_prompt_enabled' => (bool) env('JOIN_PROMPT_ENABLED', false),

];
