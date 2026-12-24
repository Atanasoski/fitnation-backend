<?php

namespace Tests\Feature;

use App\Enums\FitnessGoal;
use App\Enums\Gender;
use App\Enums\TrainingExperience;
use App\Enums\UnitSystem;
use App\Enums\WorkoutSessionStatus;
use App\Models\EquipmentType;
use App\Models\Exercise;
use App\Models\Plan;
use App\Models\SetLog;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutTemplate;
use App\Models\WorkoutTemplateExercise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The first time someone does an exercise, it opens on the weight they or their
 * coach typed into the plan. Progression keeps everything else: an exercise
 * they have done before, a plan the generator made, a Smart Workout.
 */
class TypedStartingWeightTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Progression's own estimate for a barbell press and the user below: 80 kg
     * body weight × 0.65 × 0.6 for a beginner = 31.2, on the 2.5 kg step.
     */
    private const ESTIMATE = 30;

    public function test_the_first_workout_opens_on_the_weight_typed_into_the_plan(): void
    {
        $user = $this->member();

        $row = $this->start($user, $this->planRow($this->plan($user), 60));

        $this->assertEquals(60, $row['target_weight']);
        // Not "no_history": the app would call the weight a guess, or leave it out.
        $this->assertSame('working', $row['progression_status']);
    }

    public function test_without_a_typed_weight_the_first_workout_stays_with_the_estimate(): void
    {
        $user = $this->member();

        $row = $this->start($user, $this->planRow($this->plan($user), 0));

        $this->assertEquals(self::ESTIMATE, $row['target_weight']);
        $this->assertSame('no_history', $row['progression_status']);
    }

    public function test_what_they_lifted_outranks_the_typed_weight(): void
    {
        $user = $this->member();
        $planRow = $this->planRow($this->plan($user), 60);
        $this->completedSets($user, $planRow->exercise, weight: 40, reps: 12);

        $row = $this->start($user, $planRow);

        $this->assertEquals(42.5, $row['target_weight']);
        $this->assertSame('ready', $row['progression_status']);
    }

    public function test_the_number_stored_in_a_generated_plan_is_not_a_typed_weight(): void
    {
        $user = $this->member();

        $row = $this->start($user, $this->planRow($this->plan($user, generated: true), 60));

        $this->assertEquals(self::ESTIMATE, $row['target_weight']);
        $this->assertSame('no_history', $row['progression_status']);
    }

    public function test_the_number_stored_in_a_smart_workout_is_not_a_typed_weight(): void
    {
        $user = $this->member();
        $session = WorkoutSession::factory()->create([
            'user_id' => $user->id,
            'workout_template_id' => null,
            'is_auto_generated' => true,
            'performed_at' => now(),
            'completed_at' => null,
            'status' => WorkoutSessionStatus::Active,
        ]);
        WorkoutSessionExercise::create([
            'workout_session_id' => $session->id,
            'exercise_id' => $this->barbellPress()->id,
            'order' => 0,
            'target_weight' => 60,
        ]);

        $row = $this->read($user, $session->id);

        $this->assertEquals(self::ESTIMATE, $row['target_weight']);
        $this->assertSame('no_history', $row['progression_status']);
    }

    public function test_a_bodyweight_exercise_still_has_no_target_weight(): void
    {
        $user = $this->member();
        $bodyweight = EquipmentType::firstOrCreate(['code' => 'BODYWEIGHT'], ['name' => 'Bodyweight', 'display_order' => 1]);
        $pullUp = Exercise::factory()->create(['equipment_type_id' => $bodyweight->id, 'angle_id' => null]);

        $row = $this->start($user, $this->planRow($this->plan($user), 10, $pullUp));

        $this->assertNull($row['target_weight']);
        $this->assertSame('no_history', $row['progression_status']);
    }

    public function test_pounds_typed_into_the_plan_open_the_workout_as_typed(): void
    {
        $user = $this->member(UnitSystem::Imperial);
        $planRow = $this->planRow($this->plan($user), 0);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/workout-templates/{$planRow->workout_template_id}/exercises/{$planRow->id}", ['target_weight' => 135])
            ->assertOk();

        $this->assertEquals(135, $this->start($user, $planRow)['target_weight']);
    }

    public function test_a_swap_in_the_workout_leaves_the_typed_weight_behind(): void
    {
        $user = $this->member();
        $started = $this->start($user, $this->planRow($this->plan($user), 100));

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/workout-sessions/{$started['workout_session_id']}/exercises/{$started['id']}/swap", [
                'exercise_id' => $this->barbellPress()->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.exercises.0.session_exercise.target_weight', self::ESTIMATE)
            ->assertJsonPath('data.exercises.0.session_exercise.progression_status', 'no_history');
    }

    public function test_a_swap_in_the_plan_leaves_the_typed_weight_behind(): void
    {
        $user = $this->member();
        $planRow = $this->planRow($this->plan($user), 100);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/workout-templates/{$planRow->workout_template_id}/exercises/{$planRow->id}/swap", [
                'exercise_id' => $this->barbellPress()->id,
            ])
            ->assertOk();

        $this->assertEquals(0, $planRow->fresh()->target_weight);
        $this->assertSame('no_history', $this->start($user, $planRow)['progression_status']);
    }

    /**
     * Editing a row answers with that one row, which resolves its own targets.
     */
    public function test_a_single_row_agrees_with_the_whole_workout(): void
    {
        $user = $this->member();
        $started = $this->start($user, $this->planRow($this->plan($user), 60));

        $this->actingAs($user->fresh(), 'sanctum')
            ->putJson("/api/workout-sessions/{$started['workout_session_id']}/exercises/{$started['id']}", ['target_sets' => 4])
            ->assertOk()
            ->assertJsonPath('data.target_weight', 60)
            ->assertJsonPath('data.progression_status', 'working');
    }

    public function test_the_plan_is_looked_up_once_however_many_weights_were_typed(): void
    {
        $user = $this->member();
        $queries = [];

        foreach ([1, 8] as $rows) {
            $plan = $this->plan($user);
            $first = $this->planRow($plan, 60);
            for ($order = 1; $order < $rows; $order++) {
                $this->planRow($plan, 60, workout: $first->workoutTemplate, order: $order);
            }
            $session = WorkoutSession::factory()->create([
                'user_id' => $user->id,
                'workout_template_id' => $first->workout_template_id,
                'performed_at' => now(),
                'completed_at' => null,
                'status' => WorkoutSessionStatus::Active,
            ]);
            WorkoutSessionExercise::copyFromTemplate($session, $first->workoutTemplate->workoutTemplateExercises()->get());

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->read($user->fresh(), $session->id);
            $queries[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        $this->assertSame($queries[0], $queries[1]);
    }

    private function member(UnitSystem $units = UnitSystem::Metric): User
    {
        $user = User::factory()->entitled()->create();
        $user->profile()->update([
            'fitness_goal' => FitnessGoal::MuscleGain,
            'training_experience' => TrainingExperience::Beginner,
            'gender' => Gender::Male,
            'weight' => 80,
            'height' => 180,
            'unit_system' => $units,
        ]);

        return $user->fresh('profile');
    }

    private function plan(User $user, bool $generated = false): Plan
    {
        return Plan::factory()->create(['user_id' => $user->id, 'is_auto_generated' => $generated]);
    }

    private function barbellPress(): Exercise
    {
        return Exercise::factory()->press()->barbell()->flat()->create();
    }

    private function planRow(Plan $plan, float $weight, ?Exercise $exercise = null, ?WorkoutTemplate $workout = null, int $order = 0): WorkoutTemplateExercise
    {
        return WorkoutTemplateExercise::create([
            'workout_template_id' => ($workout ?? WorkoutTemplate::factory()->create(['plan_id' => $plan->id]))->id,
            'exercise_id' => ($exercise ?? $this->barbellPress())->id,
            'order' => $order,
            'target_sets' => 3,
            'min_target_reps' => 8,
            'max_target_reps' => 12,
            'target_weight' => $weight,
            'rest_seconds' => 90,
        ]);
    }

    private function completedSets(User $user, Exercise $exercise, float $weight, int $reps): void
    {
        $session = WorkoutSession::factory()->create([
            'user_id' => $user->id,
            'workout_template_id' => null,
            'performed_at' => now()->subWeek(),
            'completed_at' => now()->subWeek()->addHour(),
            'status' => WorkoutSessionStatus::Completed,
        ]);

        foreach ([1, 2, 3] as $setNumber) {
            SetLog::create([
                'workout_session_id' => $session->id,
                'exercise_id' => $exercise->id,
                'set_number' => $setNumber,
                'weight' => $weight,
                'reps' => $reps,
                'rest_seconds' => 90,
            ]);
        }
    }

    /**
     * Start the row's workout as the app does, and read its first exercise.
     *
     * @return array<string, mixed>
     */
    private function start(User $user, WorkoutTemplateExercise $planRow): array
    {
        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/workout-sessions/start', ['template_id' => $planRow->workout_template_id])
            ->assertCreated()
            ->json('data.exercises.0.session_exercise');
    }

    /**
     * @return array<string, mixed>
     */
    private function read(User $user, int $sessionId): array
    {
        return $this->actingAs($user, 'sanctum')
            ->getJson("/api/workout-sessions/{$sessionId}")
            ->assertOk()
            ->json('data.exercises.0.session_exercise');
    }
}
