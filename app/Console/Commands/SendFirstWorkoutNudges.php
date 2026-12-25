<?php

namespace App\Console\Commands;

use App\Notifications\FirstWorkoutNudge;
use App\Services\Notifications\FirstWorkoutCandidate;
use App\Services\Notifications\FirstWorkouts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Send the First Workout Nudges that are due right now. Thin on purpose: who
 * is due is App\Services\Notifications\FirstWorkouts's answer, and running this
 * twice in the same hour sends nothing the second time because the sent record
 * is part of that answer.
 */
class SendFirstWorkoutNudges extends Command
{
    protected $signature = 'notifications:first-workouts';

    protected $description = 'Email the users who finished onboarding but have not trained yet, when it is due in their timezones';

    public function handle(): int
    {
        $due = FirstWorkouts::dueAt(CarbonImmutable::now());

        $due->each(fn (FirstWorkoutCandidate $candidate) => $candidate->user->notify(FirstWorkoutNudge::for($candidate)));

        $this->info("First Workout Nudges sent: {$due->count()}");

        return self::SUCCESS;
    }
}
