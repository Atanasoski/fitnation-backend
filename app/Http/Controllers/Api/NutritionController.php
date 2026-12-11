<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Nutrition\Deficit;
use App\Services\Nutrition\DeficitUnavailable;
use App\Services\Nutrition\NutritionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NutritionController extends Controller
{
    /**
     * Open Nutrition (issue #160): the member's one-time login link to Deficit,
     * which the app opens inside itself. Who may open it is checked again on
     * every tap, so a stale `nutrition` on the app's copy of the user opens
     * nothing.
     */
    public function open(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing(['profile', 'subscription', 'partner']);

        if (! NutritionAccess::canOpen($user)) {
            return response()->json([
                'message' => "Nutrition isn't available for this account.",
                'code' => 'nutrition_unavailable',
            ], 403);
        }

        try {
            $url = Deficit::loginUrl($user);
        } catch (DeficitUnavailable $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'nutrition_failed'], 503);
        }

        return response()->json(['url' => $url]);
    }
}
