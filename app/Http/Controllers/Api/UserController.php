<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DeleteUserRequest;
use App\Http\Resources\Api\UserResource;
use App\Jobs\ForgetNutritionMember;
use App\Services\Nutrition\Deficit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserController extends Controller
{
    /**
     * Get authenticated user.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()->load(UserResource::RELATIONS)),
        ]);
    }

    /**
     * Delete the authenticated user's account.
     *
     * Revokes all tokens, anonymizes PII, then soft-deletes the record. Once
     * that is saved, Deficit is told in the background, so the Nutrition
     * account goes too (issue #160).
     */
    public function destroy(DeleteUserRequest $request): Response
    {
        $user = $request->user();

        $user->tokens()->delete();

        $user->forceFill([
            'name' => 'Deleted User',
            'email' => 'deleted_'.$user->id.'@deleted.invalid',
            'social_provider' => null,
            'social_provider_id' => null,
        ])->save();

        $user->delete();

        if (Deficit::isConfigured()) {
            ForgetNutritionMember::dispatch($user->id);
        }

        return response()->noContent();
    }
}
