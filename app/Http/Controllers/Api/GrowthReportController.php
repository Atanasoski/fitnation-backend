<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Growth\WeeklyNumbers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The weekly growth report reads its numbers here. Counts only, read only, and
 * closed until GROWTH_REPORT_TOKEN is set (config/growth.php).
 */
class GrowthReportController extends Controller
{
    public function weekly(Request $request): JsonResponse
    {
        $token = (string) config('growth.report_token');

        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        return response()->json(WeeklyNumbers::summary());
    }
}
