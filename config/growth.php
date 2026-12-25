<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Weekly numbers
    |--------------------------------------------------------------------------
    |
    | GET /api/growth/weekly gives the weekly growth report its numbers: counts
    | of people, workouts and subscriptions, never who they are
    | (App\Services\Growth\WeeklyNumbers). The caller sends this token as a
    | bearer token. Without one set here the address answers 404. Make it with
    | `openssl rand -hex 32`.
    |
    */

    'report_token' => env('GROWTH_REPORT_TOKEN'),

];
