<?php

namespace App\Jobs;

use App\Services\Nutrition\Deficit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tell Deficit that a user deleted their account (issue #160), so it deletes
 * the account Nutrition made for them, or unlinks one that has its own
 * password. DELETE /user queues it once the deletion is saved. Deficit answers
 * the same whatever it held, so trying again is safe, and the waits give a
 * Deficit outage time to end.
 */
final class ForgetNutritionMember implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $userId) {}

    /**
     * Seconds to wait before each retry: 1 min, 5 min, 15 min, then 1 h.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(): void
    {
        Deficit::forgetMember($this->userId);
    }

    /**
     * Every try failed, each logged by Deficit: say that it stopped trying, so
     * the account can be deleted in Deficit by hand.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Nutrition: gave up telling Deficit about a deleted account', ['user_id' => $this->userId]);
    }
}
