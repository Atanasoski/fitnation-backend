<?php

namespace App\Services\Nutrition;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * A call to {@see Deficit} that did not get the answer it needed. Deficit logs
 * why before throwing, so the exception itself is not reported again: Open
 * Nutrition answers 503 with it, and ForgetNutritionMember throws it so the
 * queue tries again.
 */
final class DeficitUnavailable extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct("Nutrition isn't available right now.");
    }
}
