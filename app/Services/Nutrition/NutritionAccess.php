<?php

namespace App\Services\Nutrition;

use App\Models\Partner;
use App\Models\User;
use App\Services\Access\AccessSources;

/**
 * Who may open Nutrition (issues #160 and #163): a user whose partner offers
 * it, an admin's switch per partner, and whose Access Source is one of the
 * configured ones (config/nutrition.php). GET /user reports it as
 * `nutrition`, which shows the row in the app, and POST /nutrition/open checks
 * it again on every tap.
 *
 * Both read the user's partner and subscription relations: free when they
 * are loaded, as GET /user loads them.
 */
final class NutritionAccess
{
    public static function canOpen(User $user): bool
    {
        return self::partnerOf($user)?->offersNutrition() === true
            && in_array(AccessSources::sourceOf($user), config('nutrition.access_sources'), true);
    }

    /**
     * The user's partner. Only Fit Nation's admin accounts have none; they
     * follow the House Partner, like everyone who joined without a gym.
     */
    private static function partnerOf(User $user): ?Partner
    {
        return $user->partner ?? Partner::find(Partner::houseId());
    }
}
