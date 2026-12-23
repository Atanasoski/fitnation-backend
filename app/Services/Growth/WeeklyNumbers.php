<?php

namespace App\Services\Growth;

use App\Enums\AccessSource;
use App\Enums\FreeAccessKind;
use App\Enums\SubscriptionPeriodType;
use App\Enums\TrialGroup;
use App\Models\Device;
use App\Models\Partner;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\Access\AccessSources;
use App\Services\Admin\Insights;
use App\Services\Admin\Revenue;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * The numbers of the weekly growth report. Counts only: nothing here says who
 * anyone is. Every count is of app users (User::appUsers()).
 *
 * - weeks: the last WEEKS full weeks, Monday to Sunday in the app's timezone,
 *   newest first. The report compares the first two and shows the rest as the
 *   trend. In each: new accounts at Fit Nation and at gyms, where they are
 *   (by_region) and what they answered to "Where did you hear about us?",
 *   people who finished onboarding and how many of them got a Signup Trial,
 *   people whose first Completed Session it was, everyone who trained, and
 *   which reminders were followed by a workout.
 * - still_training: of the people who signed up 1, 2 and 4 weeks before the
 *   newest week, how many trained in it.
 * - trial_test: the two halves of the Trial Test since it began. Someone still
 *   in their free days cannot have paid yet, so judge it by `settled`, the
 *   people who signed up at least SETTLED_DAYS ago.
 * - access and subscriptions are today's state, not the week's: subscriptions
 *   keep only their latest state, so what was bought in which week is for
 *   RevenueCat to say.
 */
final class WeeklyNumbers
{
    public const WEEKS = 5;

    public const SETTLED_DAYS = 14;

    /** The same window the admin's Insights judge a nudge by. */
    public const REMINDER_WINDOW_HOURS = Insights::NUDGE_WINDOW_HOURS;

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        $thisMonday = CarbonImmutable::now()->startOfWeek(CarbonInterface::MONDAY);
        $weeks = collect(range(1, self::WEEKS))->map(fn (int $ago) => self::week($thisMonday, $ago));
        $firstSessions = self::firstSessions();

        return [
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'timezone' => config('app.timezone'),
            'weeks' => $weeks->map(fn (array $span) => self::numbersOf($span, $firstSessions))->all(),
            'still_training' => collect([1, 2, 4])->mapWithKeys(fn (int $ago) => [
                "joined_{$ago}_weeks_before" => [
                    'signed_up' => ($joined = fn () => self::signedUpIn(self::week($thisMonday, 1 + $ago)))()->count(),
                    'trained' => $joined()->trainedBetween(...$weeks[0])->count(),
                ],
            ])->all(),
            'trial_test' => collect(TrialGroup::cases())->mapWithKeys(fn (TrialGroup $group) => [
                $group->value => [
                    'everyone' => self::halfOfTheTest($group),
                    'settled' => self::halfOfTheTest($group, CarbonImmutable::now()->subDays(self::SETTLED_DAYS)),
                ],
            ])->all(),
            'access' => collect(AccessSource::cases())->mapWithKeys(fn (AccessSource $source) => [
                $source->value => AccessSources::constrain(User::query()->appUsers(), $source)->count(),
            ])->all(),
            'subscriptions' => Revenue::summary(),
        ];
    }

    /**
     * The week $ago weeks back, Monday 00:00:00 to Sunday 23:59:59. 1 is the
     * last one that is over.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private static function week(CarbonImmutable $thisMonday, int $ago): array
    {
        return [$thisMonday->subWeeks($ago), $thisMonday->subWeeks($ago - 1)->subSecond()];
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $span
     * @param  Collection<int, CarbonImmutable>  $firstSessions
     * @return array<string, mixed>
     */
    private static function numbersOf(array $span, Collection $firstSessions): array
    {
        $onboarded = fn () => User::query()->appUsers()->whereBetween('users.onboarding_completed_at', $span);
        $sessions = fn () => WorkoutSession::query()->completed()
            ->whereBetween('completed_at', $span)
            ->whereHas('user', fn (Builder $users) => $users->appUsers());

        return [
            'from' => $span[0]->toDateString(),
            'to' => $span[1]->toDateString(),
            'signups' => self::byPartner(fn () => self::signedUpIn($span)) + [
                'by_region' => self::regions(self::signedUpIn($span)->pluck('users.id')),
                'heard_from' => self::signedUpIn($span)->get(['users.heard_from'])
                    ->countBy(fn (User $user) => $user->heard_from->value ?? 'no_answer')->sortDesc()->all(),
            ],
            'onboarded' => self::byPartner($onboarded),
            'signup_trials' => $onboarded()->where('users.free_access_kind', FreeAccessKind::SignupTrial)->count(),
            'first_workouts' => $firstSessions->filter(fn (CarbonImmutable $at) => $at->betweenIncluded(...$span))->count(),
            'people_training' => $sessions()->distinct()->count('user_id'),
            'workouts' => $sessions()->count(),
            'reminders' => self::reminders($span),
        ];
    }

    /**
     * The reminders sent in these days, by kind and step of its ladder, and how
     * many were followed by a workout within REMINDER_WINDOW_HOURS. The last
     * two days of the newest week are still open when a Monday report is made,
     * so next week's report has the final count.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}  $span
     * @return array<string, array{sent: int, trained: int}>
     */
    private static function reminders(array $span): array
    {
        $sent = DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', User::query()->appUsers()->select('users.id'))
            ->whereBetween('created_at', $span)
            ->get(['type', 'notifiable_id', 'data', 'created_at'])
            ->filter(fn (DatabaseNotification $row) => isset($row->data['step']));

        $finished = WorkoutSession::query()->completed()
            ->whereIn('user_id', $sent->pluck('notifiable_id')->unique())
            ->whereBetween('completed_at', [$span[0], $span[1]->addHours(self::REMINDER_WINDOW_HOURS)])
            ->get(['user_id', 'completed_at'])
            ->groupBy('user_id');

        $wasFollowed = fn (DatabaseNotification $row) => $finished->get($row->notifiable_id, collect())->contains(
            fn (WorkoutSession $session) => $session->completed_at->isBetween(
                $row->created_at, $row->created_at->copy()->addHours(self::REMINDER_WINDOW_HOURS)
            )
        );

        return $sent
            ->groupBy(fn (DatabaseNotification $row) => class_basename($row->type)." day {$row->data['step']}")
            ->sortKeys()
            ->map(fn (Collection $rows) => ['sent' => $rows->count(), 'trained' => $rows->filter($wasFollowed)->count()])
            ->all();
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $span
     * @return Builder<User>
     */
    private static function signedUpIn(array $span): Builder
    {
        return User::query()->appUsers()->whereBetween('users.created_at', $span);
    }

    /**
     * @param  callable(): Builder<User>  $users
     * @return array{fit_nation: int, gyms: int}
     */
    private static function byPartner(callable $users): array
    {
        $house = $users()->where('users.partner_id', Partner::houseId())->count();

        return ['fit_nation' => $house, 'gyms' => $users()->count() - $house];
    }

    /**
     * Roughly where these people are, from their phone's timezone ("America",
     * "Europe"). Only people with a Device have one, so the rest are unknown.
     *
     * @param  Collection<int, int>  $userIds
     * @return array<string, int>
     */
    private static function regions(Collection $userIds): array
    {
        $timezones = Device::query()->whereIn('user_id', $userIds)->orderBy('last_seen_at')->pluck('timezone', 'user_id');

        return $userIds
            ->countBy(fn (int $id) => str($timezones[$id] ?? '')->before('/')->value() ?: 'unknown')
            ->sortDesc()
            ->all();
    }

    /**
     * When each app user finished their first workout, by user id.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private static function firstSessions(): Collection
    {
        return WorkoutSession::query()->completed()
            ->whereNotNull('completed_at')
            ->whereHas('user', fn (Builder $users) => $users->appUsers())
            ->groupBy('user_id')
            ->selectRaw('user_id, min(completed_at) as first_at')
            ->toBase()
            ->pluck('first_at', 'user_id')
            ->map(fn (string $at) => CarbonImmutable::parse($at));
    }

    /**
     * One half of the Trial Test: how many signed up, finished onboarding,
     * trained, and paid. Paid is a production subscription past its trial, also
     * one that has ended since.
     *
     * @return array{signed_up: int, onboarded: int, trained: int, paid: int}
     */
    private static function halfOfTheTest(TrialGroup $group, ?CarbonImmutable $signedUpBefore = null): array
    {
        $users = fn () => User::query()->appUsers()
            ->where('users.trial_group', $group)
            ->when($signedUpBefore, fn (Builder $query) => $query->where('users.created_at', '<=', $signedUpBefore));

        return [
            'signed_up' => $users()->count(),
            'onboarded' => $users()->whereNotNull('users.onboarding_completed_at')->count(),
            'trained' => $users()->whereHas('workoutSessions', fn (Builder $sessions) => $sessions->completed())->count(),
            'paid' => $users()->whereIn('users.id', Subscription::query()
                ->where('environment', 'production')
                ->whereIn('period_type', [SubscriptionPeriodType::Normal, SubscriptionPeriodType::Intro])
                ->select('user_id'))->count(),
        ];
    }
}
