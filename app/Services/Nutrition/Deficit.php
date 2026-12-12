<?php

namespace App\Services\Nutrition;

use App\Models\User;
use App\Models\UserProfile;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Deficit's server, which the app opens as Nutrition (issue #160). Each call
 * sends the shared secret as a bearer token (config/services.php, `deficit`),
 * must connect within 3 seconds and answer within 10, and is not retried here.
 *
 * - {@see loginUrl()}: a member tapped Nutrition. Deficit finds the account it
 *   made for them, or makes one, and answers a login link that works once, for
 *   60 seconds.
 * - {@see forgetMember()}: a member deleted their account. Deficit deletes the
 *   account it made for them, or only unlinks one that has its own password,
 *   and answers the same when nothing is linked, so this can be sent again.
 *
 * Either one logs why and throws {@see DeficitUnavailable} when the link is not
 * configured, Deficit cannot be reached, or it answers anything else.
 */
final class Deficit
{
    /** Sent for a user with no name: Deficit requires one, and email signups start without one. */
    private const UNNAMED = 'Member';

    /** Both settings are there. Without them nothing is sent to Deficit. */
    public static function isConfigured(): bool
    {
        return filled(config('services.deficit.url')) && filled(config('services.deficit.secret'));
    }

    /**
     * The member's one-time login link.
     *
     * @throws DeficitUnavailable
     */
    public static function loginUrl(User $user): string
    {
        $response = self::send($user->id, fn (PendingRequest $deficit) => $deficit->post('/api/v1/fitnation/logins', [
            'fitnation_user_id' => $user->id,
            'name' => filled($user->name) ? $user->name : self::UNNAMED,
            'email' => $user->email,
            'profile' => self::profile($user->profile),
        ]));

        $url = $response->json('data.url');

        if ($response->status() !== 201 || ! is_string($url)) {
            self::refused('Nutrition: Deficit answered no login link', $user->id, $response);
        }

        return $url;
    }

    /**
     * Tell Deficit the user with this id deleted their account.
     *
     * @throws DeficitUnavailable
     */
    public static function forgetMember(int $userId): void
    {
        $response = self::send($userId, fn (PendingRequest $deficit) => $deficit->delete('/api/v1/fitnation/members/'.$userId));

        if ($response->status() !== 204) {
            self::refused('Nutrition: Deficit did not forget a deleted account', $userId, $response);
        }
    }

    /**
     * What Deficit fills its welcome screens with, each null when unknown. Height
     * and weight are the stored centimetres and kilograms (ADR-0001), never
     * converted to the member's Unit System. Deficit leaves out what is outside
     * its own limits.
     *
     * @return array{gender: ?string, height_cm: ?int, weight_kg: ?float, fitness_goal: ?string, workout_minutes: ?int}
     */
    private static function profile(?UserProfile $profile): array
    {
        return [
            'gender' => $profile?->gender?->value,
            'height_cm' => $profile?->height,
            'weight_kg' => $profile?->weight === null ? null : (float) $profile->weight,
            'fitness_goal' => $profile?->fitness_goal?->value,
            'workout_minutes' => $profile?->workout_duration_minutes,
        ];
    }

    /**
     * @param  Closure(PendingRequest): Response  $call
     *
     * @throws DeficitUnavailable
     */
    private static function send(int $userId, Closure $call): Response
    {
        if (! self::isConfigured()) {
            Log::error('Nutrition: DEFICIT_URL or NUTRITION_LINK_SECRET is not set', ['user_id' => $userId]);

            throw new DeficitUnavailable;
        }

        try {
            return $call(Http::baseUrl(config('services.deficit.url'))
                ->withToken(config('services.deficit.secret'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10));
        } catch (ConnectionException $e) {
            Log::error('Nutrition: Deficit unreachable', ['user_id' => $userId, 'error' => $e->getMessage()]);

            throw new DeficitUnavailable;
        }
    }

    /**
     * @throws DeficitUnavailable
     */
    private static function refused(string $message, int $userId, Response $response): never
    {
        Log::error($message, [
            'user_id' => $userId,
            'status' => $response->status(),
            'message' => $response->json('message'),
        ]);

        throw new DeficitUnavailable;
    }
}
