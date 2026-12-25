<?php

namespace App\Services\WorkoutSession;

use App\Enums\ProgressionStatus;
use App\Models\Exercise;
use App\Models\User;
use App\Services\WorkoutGenerator\ProgressionCalculatorService;

/**
 * What a user should be aiming for on the exercises of a workout session: their
 * targets, and the last performance those targets were derived from.
 *
 * Both shapes the callers need live here — a whole session's rows resolved in
 * one history query, and a single row resolved on its own — so the batched and
 * per-row answers cannot drift apart. Previously the batched form was a static
 * on WorkoutSessionExerciseResource, which put a history query behind an HTTP
 * serializer and left anything outside the HTTP layer unable to ask the
 * question at all.
 *
 * Everything here speaks Canonical Units. Conversion belongs at the HTTP
 * boundary (ADR-0001) and this module has no idea unit systems exist.
 */
class SessionProgression
{
    public function __construct(private ProgressionCalculatorService $calculator) {}

    /**
     * Resolve progression for a set of session-exercise rows in one batch: one
     * history query for the whole set instead of one — in fact two — per row.
     *
     * Keyed by exercise id, so a session carrying the same exercise on several
     * rows resolves it once. Empty when there is no user to calculate against.
     *
     * @param  iterable<int, \App\Models\WorkoutSessionExercise>  $sessionExercises
     * @return array<int, array{targets: array<string, mixed>, last_performance: array<string, mixed>|null}>
     */
    public function forRows(iterable $sessionExercises, ?User $user): array
    {
        if (! $user) {
            return [];
        }

        $exercises = collect($sessionExercises)
            ->map(fn ($sessionExercise) => $sessionExercise->exercise)
            ->filter()
            ->unique('id');

        if ($exercises->isEmpty()) {
            return [];
        }

        $experience = $user->profile?->training_experience;
        $lastPerformances = $this->calculator->getLastPerformanceForExercises($exercises, $user);

        $progression = [];

        foreach ($exercises as $exercise) {
            $lastPerformance = $lastPerformances[$exercise->id] ?? null;

            $progression[$exercise->id] = [
                'targets' => $this->calculator->calculateTargetsFrom($exercise, $user, $experience, $lastPerformance),
                'last_performance' => $lastPerformance,
            ];
        }

        return $progression;
    }

    /**
     * Resolve one exercise's progression on its own. Costs a history lookup, so
     * this is for endpoints that genuinely serialize a single row — never for a
     * loop over a session's rows, which is what forRows() exists for.
     *
     * @return array{targets: array<string, mixed>, last_performance: array<string, mixed>|null}
     */
    public function forExercise(Exercise $exercise, User $user): array
    {
        $lastPerformance = $this->calculator->getLastPerformance($exercise, $user);

        return [
            'targets' => $this->calculator->calculateTargetsFrom(
                $exercise,
                $user,
                $user->profile?->training_experience,
                $lastPerformance
            ),
            'last_performance' => $lastPerformance,
        ];
    }

    /**
     * Targets used when there is no authenticated user to calculate against.
     *
     * @return array{targets: array<string, mixed>, last_performance: null}
     */
    public function withoutUser(?Exercise $exercise): array
    {
        return [
            'targets' => [
                'progression_mode' => 'double_progression',
                'target_sets' => 3,
                'min_target_reps' => 8,
                'max_target_reps' => 12,
                'target_weight' => 0,
                'total_reps_previous' => null,
                'total_reps_target' => null,
                // With no exercise there is no Default Rest to read: 90 is the column's default.
                'rest_seconds' => $exercise?->default_rest_sec ?? 90,
                'progression_status' => ProgressionStatus::NoHistory,
            ],
            'last_performance' => null,
        ];
    }

    /**
     * Which target a user actually sees, per CONTEXT.md.
     *
     * A stored sets/reps/rest value wins when it holds anything. A stored
     * target_weight wins only until there is history: a Session Target Weight
     * is recomputed on every read from the user's latest completed session, and
     * before the first one it is the weight typed into the plan (see
     * typedStartingWeight()). In total_reps mode the rep bounds are
     * meaningless and are suppressed.
     *
     * Per-row rather than part of forRows(), which keys by exercise id: two rows
     * carrying the same exercise share a calculation but resolve separately.
     *
     * A Deload Week session holds the Working Weight in both directions
     * (ADR-0011): the last working session's weight, never raised, and no
     * lighter-weight offer.
     *
     * Reads the row's session for its deload flag and its plan. Callers
     * resolving many rows hand each row the session they already hold
     * (setRelation), or every row lazy-loads it.
     *
     * @param  \App\Models\WorkoutSessionExercise  $row
     * @param  array{targets: array<string, mixed>, last_performance: array<string, mixed>|null}  $resolved
     * @return array<string, mixed>
     */
    public function targetsFor($row, array $resolved): array
    {
        $calculated = $resolved['targets'];
        $lastPerformance = $resolved['last_performance'];
        $isDeload = (bool) $row->workoutSession?->is_deload;
        $isTotalReps = ($calculated['progression_mode'] ?? 'double_progression') === 'total_reps';

        $targets = [
            'progression_mode' => $calculated['progression_mode'],
            'target_sets' => $row->target_sets ?: $calculated['target_sets'],
            'min_target_reps' => $row->min_target_reps ?: $calculated['min_target_reps'],
            'max_target_reps' => $row->max_target_reps ?: $calculated['max_target_reps'],
            'target_weight' => $isDeload && ! $isTotalReps && $lastPerformance !== null
                ? $lastPerformance['weight']
                : $this->typedStartingWeight($row, $resolved) ?? $calculated['target_weight'],
            'total_reps_previous' => $calculated['total_reps_previous'],
            'total_reps_target' => $calculated['total_reps_target'],
            'rest_seconds' => $row->rest_seconds ?: $calculated['rest_seconds'],
        ];

        // The equipment step behind the target: what a raise added, and the one
        // step down the app can offer after a session that was too hard.
        $exercise = $row->exercise;
        $step = $exercise ? $this->calculator->getWeightIncrement($exercise) : 0.0;
        $targets['weight_step'] = $step > 0 ? $step : null;
        $targets['target_weight_lowered'] = ! $isDeload && $exercise && $targets['target_weight'] > 0
            ? $this->calculator->lowerByOneStep((float) $targets['target_weight'], $exercise)
            : null;

        if ($isTotalReps) {
            $targets['min_target_reps'] = null;
            $targets['max_target_reps'] = null;

            // A deload session asks for recovery, not a new total: no "beat
            // last week + 1" during the deload (ADR-0008).
            if ($isDeload) {
                $targets['total_reps_target'] = null;
            }
        }

        return $targets;
    }

    /**
     * Where the user stands: the verdict on their last working session, as
     * the app reads it.
     *
     * Not judged against this row's range. The calculator judged each logged
     * set against its own Logged Range, the range it was prescribed when it
     * was logged, and the same verdict decided target_weight, so the status
     * and the weight cannot disagree (ADR-0011). Today's range is only today's
     * target.
     *
     * A Deload Week session holds the weight, so it reads "working", or
     * "no_history" when there is no working session to hold.
     *
     * A typed starting weight reads "working" too: it holds until there is a
     * session to judge. "no_history" would tell the app that the weight is
     * progression's own estimate.
     *
     * @param  \App\Models\WorkoutSessionExercise  $row
     * @param  array{targets: array<string, mixed>, last_performance: array<string, mixed>|null}  $resolved
     */
    public function statusFor($row, array $resolved): ProgressionStatus
    {
        if ($this->typedStartingWeight($row, $resolved) !== null) {
            return ProgressionStatus::Working;
        }

        if ($row->workoutSession?->is_deload) {
            return ProgressionStatus::unjudged($resolved['last_performance'] !== null);
        }

        return $resolved['targets']['progression_status'] ?? ProgressionStatus::NoHistory;
    }

    /**
     * The weight the user or their coach typed into the plan for this row,
     * while the user has no history on the exercise: where they start
     * (GLOSSARY.md, Working Weight). Null when nobody typed one, and then
     * progression's own estimate stands.
     *
     * @param  \App\Models\WorkoutSessionExercise  $row
     * @param  array{targets: array<string, mixed>, last_performance: array<string, mixed>|null}  $resolved
     */
    private function typedStartingWeight($row, array $resolved): ?float
    {
        $weight = (float) $row->target_weight;

        $canStartOnIt = $weight > 0
            && $resolved['last_performance'] === null
            && $resolved['targets']['progression_mode'] !== 'total_reps';

        // Asked last: it reads the session's plan from the database.
        return $canStartOnIt && $row->workoutSession?->followsWrittenPlan() ? $weight : null;
    }
}
