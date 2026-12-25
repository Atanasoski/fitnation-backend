<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\FreeAccessKind;
use App\Enums\HeardFrom;
use App\Enums\TrialGroup;
use App\Enums\WorkoutSessionStatus;
use App\Models\Device;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Notifications\InactivityNudge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /api/growth/weekly: what the weekly growth report reads. Counts only,
 * behind its own token.
 */
class GrowthReportTest extends TestCase
{
    use RefreshDatabase;

    private Partner $house;

    private Partner $gym;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday: the last full week is Monday 14 to Sunday 20 December.
        $this->travelTo('2026-12-23 12:00:00');
        $this->house = Partner::factory()->create(['name' => 'Fit Nation']);
        $this->gym = Partner::factory()->create();
        config(['partners.house_partner_id' => $this->house->id, 'growth.report_token' => 'report-token']);
    }

    public function test_without_a_token_on_the_server_the_address_does_not_exist(): void
    {
        config(['growth.report_token' => null]);

        $this->getJson('/api/growth/weekly')->assertNotFound();
        $this->withToken('')->getJson('/api/growth/weekly')->assertNotFound();
    }

    public function test_it_answers_only_to_the_token(): void
    {
        $this->getJson('/api/growth/weekly')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/growth/weekly')->assertUnauthorized();
        // A signed-in user of the app is not the report.
        $this->withToken($this->member('2026-12-15')->createToken('auth-token')->plainTextToken)
            ->getJson('/api/growth/weekly')->assertUnauthorized();

        $this->report()->assertOk();
    }

    public function test_the_weeks_are_the_last_five_full_ones_monday_to_sunday(): void
    {
        $weeks = $this->report()->json('weeks');

        $this->assertSame(['2026-12-14', '2026-12-07', '2026-11-30', '2026-11-23', '2026-11-16'], array_column($weeks, 'from'));
        $this->assertSame(['2026-12-20', '2026-12-13', '2026-12-06', '2026-11-29', '2026-11-22'], array_column($weeks, 'to'));
    }

    public function test_it_counts_the_new_people_of_each_week(): void
    {
        $american = $this->member('2026-12-14 00:00:00', ['heard_from' => HeardFrom::Instagram]);
        Device::factory()->create(['user_id' => $american->id, 'timezone' => 'America/New_York']);
        $this->member('2026-12-20 23:59:59', [
            'onboarding_completed_at' => '2026-12-20 23:59:59',
            'free_access_kind' => FreeAccessKind::SignupTrial,
        ]);
        $this->member('2026-12-16', ['partner_id' => $this->gym->id, 'heard_from' => HeardFrom::Instagram]);
        $this->member('2026-12-13 23:59:59');
        $this->member('2026-12-21 00:00:00');
        $this->staff('2026-12-16');

        [$week, $before] = $this->report()->json('weeks');

        $this->assertSame(['fit_nation' => 2, 'gyms' => 1], array_intersect_key($week['signups'], ['fit_nation' => 1, 'gyms' => 1]));
        $this->assertEquals(['America' => 1, 'unknown' => 2], $week['signups']['by_region']);
        $this->assertEquals(['instagram' => 2, 'no_answer' => 1], $week['signups']['heard_from']);
        $this->assertSame(['fit_nation' => 1, 'gyms' => 0], $week['onboarded']);
        $this->assertSame(1, $week['signup_trials']);
        $this->assertSame(1, $before['signups']['fit_nation']);
    }

    public function test_it_counts_who_trained_and_whose_first_workout_it_was(): void
    {
        $regular = $this->member('2026-11-01');
        $this->workout($regular, '2026-12-08');
        $this->workout($regular, '2026-12-15');
        $this->workout($regular, '2026-12-17');
        $this->workout($this->member('2026-12-15'), '2026-12-16');
        $this->workout($this->member('2026-12-15'), null);
        $this->workout($this->staff('2026-11-01'), '2026-12-16');

        [$week, $before] = $this->report()->json('weeks');

        $this->assertSame([2, 3, 1], [$week['people_training'], $week['workouts'], $week['first_workouts']]);
        $this->assertSame([1, 1, 1], [$before['people_training'], $before['workouts'], $before['first_workouts']]);
    }

    public function test_it_says_how_many_of_the_people_who_joined_earlier_still_train(): void
    {
        $this->workout($this->member('2026-12-08'), '2026-12-15');
        $this->workout($this->member('2026-12-09'), '2026-12-10');
        $this->member('2026-12-02');
        $this->workout($this->member('2026-11-18'), '2026-12-20 23:00:00');

        $this->report()->assertJsonPath('still_training', [
            'joined_1_weeks_before' => ['signed_up' => 2, 'trained' => 1],
            'joined_2_weeks_before' => ['signed_up' => 1, 'trained' => 0],
            'joined_4_weeks_before' => ['signed_up' => 1, 'trained' => 1],
        ]);
    }

    public function test_it_says_which_reminders_were_followed_by_a_workout(): void
    {
        [$back, $tooLate, $never] = [$this->member('2026-11-01'), $this->member('2026-11-01'), $this->member('2026-11-01')];
        foreach ([$back, $tooLate, $never] as $user) {
            $this->remind($user, 3, '2026-12-15 18:00:00');
        }
        $this->workout($back, '2026-12-17 17:59:00');
        $this->workout($tooLate, '2026-12-17 18:01:00');
        $this->workout($never, '2026-12-15 17:00:00');
        $this->remind($never, 7, '2026-12-13 18:00:00');

        [$week, $before] = $this->report()->json('weeks');

        $this->assertSame(['InactivityNudge day 3' => ['sent' => 3, 'trained' => 1]], $week['reminders']);
        $this->assertSame(['InactivityNudge day 7' => ['sent' => 1, 'trained' => 1]], $before['reminders']);
    }

    public function test_it_compares_the_two_halves_of_the_trial_test(): void
    {
        $store = fn (string $at) => $this->member($at, ['trial_group' => TrialGroup::StoreTrial, 'onboarding_completed_at' => $at]);
        Subscription::factory()->create(['user_id' => $store('2026-12-01')->id]);
        Subscription::factory()->expired()->create(['user_id' => $store('2026-12-02')->id]);
        Subscription::factory()->trial()->create(['user_id' => $store('2026-12-20')->id]);
        Subscription::factory()->sandbox()->create(['user_id' => $store('2026-12-03')->id]);
        $this->member('2026-12-20', ['trial_group' => TrialGroup::FreeWeek]);
        $this->member('2026-12-01');

        $this->report()
            ->assertJsonPath('trial_test.store_trial.everyone', ['signed_up' => 4, 'onboarded' => 4, 'trained' => 0, 'paid' => 2])
            ->assertJsonPath('trial_test.store_trial.settled', ['signed_up' => 3, 'onboarded' => 3, 'trained' => 0, 'paid' => 2])
            ->assertJsonPath('trial_test.free_week.everyone', ['signed_up' => 1, 'onboarded' => 0, 'trained' => 0, 'paid' => 0])
            ->assertJsonPath('trial_test.free_week.settled.signed_up', 0);
    }

    /** The report may be shared, so nothing in it can point at a person. */
    public function test_it_never_says_who_anyone_is(): void
    {
        $user = $this->member('2026-12-15', ['name' => 'Zoe Quill', 'email' => 'zoe.quill@example.com']);
        $this->workout($user, '2026-12-16');
        Subscription::factory()->create(['user_id' => $user->id]);

        $body = $this->report()->assertOk()->getContent();

        $this->assertStringNotContainsStringIgnoringCase('zoe', $body);
        $this->assertStringNotContainsString('user_id', $body);
        $this->assertStringNotContainsString('email', $body);
    }

    private function report(): TestResponse
    {
        return $this->withToken('report-token')->getJson('/api/growth/weekly');
    }

    /** @param array<string, mixed> $attributes */
    private function member(string $signedUpAt, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['partner_id' => $this->house->id, 'created_at' => $signedUpAt]);
    }

    private function staff(string $signedUpAt): User
    {
        $user = $this->member($signedUpAt);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']));

        return $user;
    }

    private function remind(User $user, int $step, string $at): void
    {
        $now = now();
        $this->travelTo($at);
        $user->notify(new InactivityNudge($step));
        $this->travelTo($now);
    }

    /** A Completed Session at $finishedAt, or one still open when null. */
    private function workout(User $user, ?string $finishedAt): void
    {
        WorkoutSession::factory()->create([
            'user_id' => $user->id,
            'performed_at' => $finishedAt ?? now(),
            'completed_at' => $finishedAt,
            'status' => $finishedAt ? WorkoutSessionStatus::Completed : WorkoutSessionStatus::Active,
        ]);
    }
}
