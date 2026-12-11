<?php

use App\Enums\AccessSource;

return [

    /*
    |--------------------------------------------------------------------------
    | Nutrition in the app
    |--------------------------------------------------------------------------
    |
    | Members open Nutrition, Deficit's nutrition tracker, from the Profile tab,
    | inside the app (issue #160; Deficit's address and the shared secret are
    | config/services.php, `deficit`). Testers first: unless `open_to` is
    | `everyone`, only the account ids in `testers` may open it, so a typo
    | opens it to nobody. Either way the member needs one of these Access
    | Sources (CONTEXT.md), which read the same whether or not subscriptions
    | are enforced. Leaving one out hides Nutrition from its members.
    |
    */

    'open_to' => env('NUTRITION_OPEN_TO', 'testers'),

    'testers' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('NUTRITION_TESTERS', '')),
    ))),

    'access_sources' => [
        // Paying: a store subscription, its trial, cancelled with paid time
        // left, a billing issue the store is retrying, a pause that starts
        // when the paid time runs out
        AccessSource::Subscribed,
        AccessSource::Trial,
        AccessSource::Cancelled,
        AccessSource::BillingIssue,
        AccessSource::Paused,
        // Their gym pays
        AccessSource::Sponsored,
        // The free days after onboarding
        AccessSource::SignupTrial,
        // Free access an admin granted
        AccessSource::Complimentary,
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Nutrition Parser
    |--------------------------------------------------------------------------
    |
    | This option controls the default nutrition parser that will be used
    | when parsing food text. Supported: "openai", "nutritionix"
    |
    */

    'default_parser' => env('NUTRITION_PARSER', 'openai'),

    /*
    |--------------------------------------------------------------------------
    | OpenAI Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the OpenAI nutrition parser.
    |
    */

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Nutritionix Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the Nutritionix nutrition parser.
    | Get your keys at: https://www.nutritionix.com/business/api
    |
    */

    'nutritionix' => [
        'app_id' => env('NUTRITIONIX_APP_ID'),
        'app_key' => env('NUTRITIONIX_APP_KEY'),
    ],

];
