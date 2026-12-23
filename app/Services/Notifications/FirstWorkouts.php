<?php

namespace App\Services\Notifications;

use App\Enums\WorkoutSessionStatus;
use App\Models\User;
use App\Notifications\FirstWorkoutNudge;
use App\Services\Plan\ProgramProgress;
use App\Support\StoredClock;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * The First Workout Nudge rule, as a read: who is due one at this instant.
 *
 * A user is due when, in their own time, it is the nudge hour on a day of the
 * ladder (1, 4, 6), counted in local calendar days from the day they finished
 * onboarding, and that step has not been sent yet. Each step belongs to its own
 * day: a missed one is skipped, never sent late, because the last one can say
 * that a trial ends tomorrow. That also keeps switching this on from emailing
 * everyone who signed up long ago.
 *
 * Not due, whatever the day: someone who has trained or is training (a
 * Completed or an active session), someone the paywall stops, someone without a
 * program to start, and someone who unsubscribed.
 *
 * "Their own time" is read as UnfinishedAccounts reads it: the timezone of
 * their most recently seen Device, or the home timezone without one. The Push
 * Switch is not consulted, because this is mail.
 */
final class FirstWorkouts
{
    /**
     * @return Collection<int, FirstWorkoutCandidate>
     */
    public static function dueAt(CarbonImmutable $now): Collection
    {
        if (! config('notifications.first_workout.enabled')) {
            return collect();
        }

        $hour = LocalHour::fromConfig('notifications.first_workout.local_hour');
        $homeIsAtTheHour = $hour->isNow($now, LocalHour::home());
        $deviceTimezones = LocalHour::timezoneOfLatestDevice($hour->deviceTimezonesNow($now));

        if (! $homeIsAtTheHour && $deviceTimezones->isEmpty()) {
            return collect();
        }

        $ladder = config('notifications.first_workout.ladder');

        $users = User::query()
            // Two days of slack around the ladder: local days, not hours, decide.
            ->whereBetween('onboarding_completed_at', StoredClock::between($now->subDays(max($ladder) + 2), $now))
            ->where(function ($query) use ($deviceTimezones, $homeIsAtTheHour) {
                $query->whereKey($deviceTimezones->keys()->all());

                if ($homeIsAtTheHour) {
                    $query->orWhereDoesntHave('devices');
                }
            })
            ->notificationSettingOn(FirstWorkoutNudge::SETTING, FirstWorkoutNudge::DEFAULT)
            ->whereDoesntHave('workoutSessions', fn ($sessions) => $sessions
                ->whereIn('status', [WorkoutSessionStatus::Completed, WorkoutSessionStatus::Active]))
            ->with(['partner', 'subscription', 'activeProgram'])
            ->get();

        if ($users->isEmpty()) {
            return collect();
        }

        $sent = SentRecord::since(FirstWorkoutNudge::class, $users->modelKeys(), $users->min('onboarding_completed_at'));

        return $users
            ->map(function (User $user) use ($now, $deviceTimezones, $sent, $ladder) {
                $timezone = $deviceTimezones[$user->id] ?? LocalHour::home();
                $day = LocalHour::wholeDaysBetween(CarbonImmutable::instance($user->onboarding_completed_at), $now, $timezone);

                if (! in_array($day, $ladder, true) || ! $user->hasAppAccess()) {
                    return null;
                }

                if ($sent->for($user->id)->contains(fn (DatabaseNotification $row) => ($row->data['step'] ?? null) === $day)) {
                    return null;
                }

                $workout = $user->activeProgram ? ProgramProgress::for($user->activeProgram, $user)->nextWorkout() : null;

                if ($workout === null || $workout->exercises->isEmpty()) {
                    return null;
                }

                return new FirstWorkoutCandidate($user, $day, $workout, trialEndsTomorrow: $user->isOnSignupTrial()
                    && LocalHour::wholeDaysBetween($now, CarbonImmutable::instance($user->grace_period_ends_at), $timezone) === 1);
            })
            ->filter()
            ->values();
    }
}
