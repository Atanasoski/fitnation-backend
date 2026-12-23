<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enforcement
    |--------------------------------------------------------------------------
    |
    | Off, nobody is gated: RequiresSubscription lets every authenticated
    | request through and User::entitlements() reports every entitlement for
    | everyone, so the app never shows a paywall. That lets the subscription
    | code deploy dark. Switch it on per environment once the stores and the
    | RevenueCat webhook are live. Webhooks are processed either way, so
    | subscription rows are already correct when the gate comes on.
    |
    */

    'enforced' => env('SUBSCRIPTIONS_ENFORCED', false),

    /*
    |--------------------------------------------------------------------------
    | Sign-up trial
    |--------------------------------------------------------------------------
    |
    | Days of app access a new user gets when onboarding completes, with no
    | card and no store involved (User::startSignupTrial, called from
    | WelcomePlanGenerationService). It reuses grace_period_ends_at, with
    | free_access_kind `signup_trial`, so the paywall takes over when the date
    | passes. 0 disables it. GET /user reports it as signup_trial_days. The
    | launch grace command is unaffected: it only touches users who were never
    | granted anything.
    |
    */

    'signup_trial_days' => (int) env('SUBSCRIPTIONS_SIGNUP_TRIAL_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Trial Test
    |--------------------------------------------------------------------------
    |
    | Of every 100 new customers without a gym, how many start with the
    | store's own free trial instead of our sign-up trial: right after
    | onboarding they meet the paywall, which sells the plans in RevenueCat's
    | `store-trial` offering (App\Enums\TrialGroup). 50 runs the test, 0 is
    | off, and 100 gives it to everyone once it has won.
    |
    | Before it goes above 0, two things must be true. The offering exists and
    | its products are approved in both stores: without it these customers
    | would get no free days at all. And the app version that explains the
    | trial (1.0.16) is out for everyone. Back at 0, customers already in the
    | store half are treated like everyone else.
    |
    */

    'store_trial_percent' => (int) env('SUBSCRIPTIONS_STORE_TRIAL_PERCENT', 0),

    /*
    |--------------------------------------------------------------------------
    | Sandbox purchases in production
    |--------------------------------------------------------------------------
    |
    | Production ignores RevenueCat sandbox purchases, in the webhook and the
    | sync, so a test purchase never unlocks a real account. These user IDs
    | are the exception: App Review buys with a sandbox account, so the review
    | account's ID goes here, or its purchase unlocks nothing. Accepting every
    | sandbox purchase is not an option: dev and production share one
    | RevenueCat project with numeric user IDs, so dev user 4's test purchase
    | would unlock production user 4. See SandboxAllowList. Comma-separated.
    |
    */

    'sandbox_user_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('SUBSCRIPTIONS_SANDBOX_USER_IDS', '')),
    ))),

];
