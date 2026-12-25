<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\WorkoutTemplate;

/**
 * One user the rule says is due a First Workout Nudge right now: which step of
 * the ladder this is, the workout waiting for them, and whether their Signup
 * Trial ends on the next day of their own calendar.
 */
final readonly class FirstWorkoutCandidate
{
    public function __construct(
        public User $user,
        public int $step,
        public WorkoutTemplate $workout,
        public bool $trialEndsTomorrow,
    ) {}
}
