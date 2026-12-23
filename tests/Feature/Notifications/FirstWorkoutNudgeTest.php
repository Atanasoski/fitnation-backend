<?php

namespace Tests\Feature\Notifications;

use App\Enums\FreeAccessKind;
use App\Enums\WorkoutSessionStatus;
use App\Models\Device;
use App\Models\Exercise;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutTemplate;
use App\Models\WorkoutTemplateExercise;
use App\Notifications\FirstWorkoutNudge;
use App\Services\Notifications\FirstWorkoutCandidate;
use App\Services\Notifications\FirstWorkouts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The First Workout Nudge (CONTEXT.md): an email to people who finished
 * onboarding, can use the app and have not trained yet. Instants are written
 * in UTC. Skopje is UTC+1 in December, so 10:00 there is 09:00 UTC, and 10:00
 * in New York is 15:00 UTC. Everyone here finished onboarding on Tuesday 1
 * December unless a test says otherwise.
 */
class FirstWorkoutNudgeTest extends TestCase
{
    use RefreshDatabase;

    private const ONBOARDED = '2026-12-01 18:00:00 UTC';

    protected function setUp(): void
    {
        parent::setUp();

        config(['subscriptions.enforced' => true, 'notifications.first_workout.enabled' => true]);
    }

    public function test_it_sends_nothing_until_it_is_switched_on(): void
    {
        $this->newUser();
        $this->assertSame([1], $this->stepsDueAt('2026-12-02 09:00:00 UTC'));

        // Off is what the server starts with.
        config(['notifications.first_workout.enabled' => (require config_path('notifications.php'))['first_workout']['enabled']]);

        $this->assertSame([], $this->stepsDueAt('2026-12-02 09:00:00 UTC'));
    }

    public function test_the_ladder_is_one_then_four_then_six_days_and_then_silence(): void
    {
        $user = $this->newUser();
        $sentOn = [];

        foreach (range(1, 20) as $december) {
            $now = "2026-12-{$december} 09:00:00 UTC";
            foreach ($this->stepsDueAt($now) as $step) {
                $sentOn[$december] = $step;
                $this->markSent($user, $step, $now);
            }
        }

        $this->assertSame([2 => 1, 5 => 4, 7 => 6], $sentOn);
    }

    public function test_it_is_due_at_ten_in_the_users_own_time_and_only_once(): void
    {
        $home = $this->newUser();
        $newYorker = $this->newUser();
        Device::factory()->create(['user_id' => $newYorker->id, 'timezone' => 'America/New_York']);

        $this->assertSame([], $this->usersDueAt('2026-12-02 08:30:00 UTC'));
        $this->assertSame([$home->id], $this->usersDueAt('2026-12-02 09:30:00 UTC'));
        $this->assertSame([$newYorker->id], $this->usersDueAt('2026-12-02 15:00:00 UTC'));

        $this->markSent($home, 1, '2026-12-02 09:00:00 UTC');
        $this->assertSame([], $this->usersDueAt('2026-12-02 09:30:00 UTC'));
    }

    /** Otherwise switching it on would email everyone who signed up and left, long ago. */
    public function test_a_missed_step_is_never_sent_late(): void
    {
        $this->newUser();

        $this->assertSame([], $this->stepsDueAt('2026-12-03 09:00:00 UTC'));
        $this->assertSame([], $this->stepsDueAt('2027-03-01 09:00:00 UTC'));
    }

    public function test_whoever_trained_or_is_training_hears_nothing(): void
    {
        foreach ([WorkoutSessionStatus::Completed, WorkoutSessionStatus::Active] as $status) {
            WorkoutSession::factory()->create([
                'user_id' => $this->newUser()->id,
                'status' => $status,
                'completed_at' => $status === WorkoutSessionStatus::Completed ? '2026-12-01 19:00:00' : null,
            ]);
        }

        $this->assertSame([], $this->stepsDueAt('2026-12-02 09:00:00 UTC'));
    }

    public function test_whoever_the_paywall_stops_hears_nothing_and_whoever_pays_does(): void
    {
        $noAccess = ['grace_period_ends_at' => null, 'free_access_kind' => null];
        $this->newUser($noAccess);
        $subscriber = $this->newUser($noAccess);
        Subscription::factory()->trial()->create(['user_id' => $subscriber->id, 'expires_at' => '2026-12-08 18:00:00']);

        $this->assertSame([$subscriber->id], $this->usersDueAt('2026-12-02 09:00:00 UTC'));
    }

    public function test_who_else_is_never_a_candidate(): void
    {
        $this->newUser(['onboarding_completed_at' => null]);
        $this->newUser(['notification_settings' => ['first_workout_email' => false]]);
        $this->newUser()->delete();
        $this->newUser()->plans()->update(['is_active' => false]);
        // Turning the weekly summary or push off says nothing about this one.
        $control = $this->newUser(['notification_settings' => ['weekly_summary_email' => false], 'push_enabled' => false]);

        $this->assertSame([$control->id], $this->usersDueAt('2026-12-02 09:00:00 UTC'));
    }

    public function test_the_first_email_names_the_workout_and_what_is_in_it(): void
    {
        $partner = Partner::factory()->create(['name' => 'Iron Temple']);
        $user = $this->newUser(['name' => 'Alex', 'partner_id' => $partner->id]);

        $mail = $this->sendAt('2026-12-02 09:00:00 UTC');

        $this->assertSame($user->email, $mail->getTo()[0]->getAddress());
        $this->assertSame('Your first workout is ready', $mail->getSubject());
        foreach (['Hello, Alex!', 'Push Day', 'Bench Press, Cable Fly, Triceps Pushdown', 'Open the app', 'Iron Temple', route('app.get')] as $text) {
            $this->assertStringContainsString($text, $mail->getHtmlBody());
            $this->assertStringContainsString($text, $mail->getTextBody());
        }
        $this->assertSame(
            ['step' => 1, 'title' => 'Your first workout is ready'],
            collect($user->notifications()->sole()->data)->only('step', 'title')->all(),
        );
    }

    public function test_the_second_email_asks_for_one_exercise(): void
    {
        $this->newUser();

        $mail = $this->sendAt('2026-12-05 09:00:00 UTC');

        $this->assertSame('Short on time? One exercise is enough', $mail->getSubject());
        $this->assertStringContainsString('Do only Bench Press, then finish there.', $mail->getTextBody());
    }

    public function test_the_last_email_says_the_free_trial_ends_tomorrow_only_when_it_does(): void
    {
        $this->newUser();
        $this->assertSame('Your free trial ends tomorrow', $this->sendAt('2026-12-07 09:00:00 UTC')->getSubject());

        $this->newUser(['free_access_kind' => FreeAccessKind::Complimentary]);
        $this->newUser(['grace_period_ends_at' => '2026-12-15 18:00:00']);
        $this->assertSame([false, false], FirstWorkouts::dueAt(CarbonImmutable::parse('2026-12-07 09:00:00 UTC'))
            ->map(fn (FirstWorkoutCandidate $candidate) => $candidate->trialEndsTomorrow)->all());
    }

    /** The privacy policy lets us send reminders about someone's own plan, not marketing. */
    public function test_no_email_sells_anything(): void
    {
        foreach (['2026-12-02', '2026-12-05', '2026-12-07'] as $day) {
            $user = $this->newUser();
            $mail = $this->sendAt("{$day} 09:00:00 UTC");
            $user->delete();

            // Without the unsubscribe line, the one place the word belongs.
            $body = str_ireplace('unsubscribe', '', $mail->getSubject().$mail->getTextBody());
            $this->assertDoesNotMatchRegularExpression('/subscri|price|\$|discount|offer|upgrade|\bpay/i', $body);
        }
    }

    public function test_one_click_stops_these_and_nothing_else(): void
    {
        $user = $this->newUser();
        $mail = $this->sendAt('2026-12-02 09:00:00 UTC');

        $link = trim($mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString(), '<>');
        $this->assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertStringContainsString($link, $mail->getTextBody());

        $this->post($link, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('You won\'t get these reminders any more', escape: true);

        $this->assertSame(['first_workout_email' => false], $user->fresh()->notification_settings);
        $this->get(str_replace("/unsubscribe/{$user->id}?", '/unsubscribe/'.$this->newUser()->id.'?', $link))->assertForbidden();
    }

    public function test_it_runs_twice_an_hour_like_the_others(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => str_contains($event->command ?? '', 'notifications:first-workouts'));

        $this->assertSame('0,30 * * * *', $event->expression);
    }

    /** Someone who finished onboarding on 1 December, with a week of Signup Trial and a program. */
    private function newUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + [
            'onboarding_completed_at' => CarbonImmutable::parse(self::ONBOARDED)->setTimezone(config('app.timezone')),
            'grace_period_ends_at' => CarbonImmutable::parse(self::ONBOARDED)->addDays(7)->setTimezone(config('app.timezone')),
            'free_access_kind' => FreeAccessKind::SignupTrial,
        ]);
        $program = Plan::factory()->program()->create(['user_id' => $user->id, 'is_active' => true]);

        foreach (['Push Day' => ['Bench Press', 'Cable Fly', 'Triceps Pushdown'], 'Pull Day' => ['Barbell Row']] as $name => $exercises) {
            $workout = WorkoutTemplate::factory()->create([
                'plan_id' => $program->id, 'name' => $name, 'order_index' => $name === 'Push Day' ? 0 : 1,
            ]);
            foreach ($exercises as $order => $exercise) {
                WorkoutTemplateExercise::create([
                    'workout_template_id' => $workout->id,
                    'exercise_id' => Exercise::factory()->create(['name' => $exercise])->id,
                    'order' => $order, 'target_sets' => 3, 'min_target_reps' => 8, 'max_target_reps' => 12, 'rest_seconds' => 90,
                ]);
            }
        }

        return $user;
    }

    /** @return list<int> */
    private function stepsDueAt(string $instant): array
    {
        return $this->dueAt($instant)->map(fn (FirstWorkoutCandidate $candidate) => $candidate->step)->all();
    }

    /** @return list<int> */
    private function usersDueAt(string $instant): array
    {
        return $this->dueAt($instant)->map(fn (FirstWorkoutCandidate $candidate) => $candidate->user->id)->all();
    }

    private function dueAt(string $instant): \Illuminate\Support\Collection
    {
        $this->travelTo(CarbonImmutable::parse($instant));

        return FirstWorkouts::dueAt(CarbonImmutable::parse($instant));
    }

    private function markSent(User $user, int $step, string $at): void
    {
        $this->travelTo(CarbonImmutable::parse($at));
        $user->notify(new FirstWorkoutNudge($step, 'Push Day', ['Bench Press']));
    }

    /** Runs the command at that instant and returns the one email it sent. */
    private function sendAt(string $instant): Email
    {
        $this->travelTo(CarbonImmutable::parse($instant));
        $transport = Mail::mailer()->getSymfonyTransport();
        $before = $transport->messages()->count();

        $this->artisan('notifications:first-workouts')->expectsOutputToContain('1')->assertSuccessful();

        $this->assertSame($before + 1, $transport->messages()->count());

        return $transport->messages()->last()->getOriginalMessage();
    }
}
