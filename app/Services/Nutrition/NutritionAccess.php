<?php

namespace App\Services\Nutrition;

use App\Models\User;
use App\Services\Access\AccessSources;

/**
 * Who may open Nutrition (issue #160, config/nutrition.php): while it is open
 * to testers only, an account on the tester list; either way, a user whose
 * Access Source is one of the configured ones. GET /user reports it as
 * `nutrition`, which shows the row in the app, and POST /nutrition/open checks
 * it again on every tap.
 *
 * The Access Source reads the user's subscription and partner relations:
 * free when they are loaded, as GET /user loads them.
 */
final class NutritionAccess
{
    public static function canOpen(User $user): bool
    {
        return self::isOpenTo($user)
            && in_array(AccessSources::sourceOf($user), config('nutrition.access_sources'), true);
    }

    private static function isOpenTo(User $user): bool
    {
        return config('nutrition.open_to') === 'everyone'
            || in_array($user->id, config('nutrition.testers'), true);
    }
}
