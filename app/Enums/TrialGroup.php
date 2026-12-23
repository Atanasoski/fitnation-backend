<?php

namespace App\Enums;

use App\Models\Partner;

/**
 * Which free days a new customer starts with, while the Trial Test runs
 * (CONTEXT.md). Drawn once, when the account is created, and kept, because the
 * two groups are compared on paying users per 100 sign-ups. Stored as
 * users.trial_group; null is an account that was never part of the test.
 */
enum TrialGroup: string
{
    /** Our Signup Trial after onboarding, the paywall when it ends. */
    case FreeWeek = 'free_week';

    /** The paywall right after onboarding, selling plans that start with a store trial. */
    case StoreTrial = 'store_trial';

    /** The RevenueCat offering that holds the plans with a store trial. */
    public const STORE_TRIAL_OFFERING = 'store-trial';

    /**
     * The group for an account being created at this partner. None while the
     * test is off, and none for gym signups: their gym decides what they see.
     */
    public static function forNewAccount(int $partnerId): ?self
    {
        $percent = self::storeTrialPercent();

        if ($percent === 0 || $partnerId !== Partner::houseId()) {
            return null;
        }

        return random_int(1, 100) <= $percent ? self::StoreTrial : self::FreeWeek;
    }

    /** How many of 100 new customers start with a store trial; 0 is the test switched off. */
    public static function storeTrialPercent(): int
    {
        return min(100, max(0, (int) config('subscriptions.store_trial_percent', 0)));
    }
}
