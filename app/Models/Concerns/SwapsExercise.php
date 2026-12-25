<?php

namespace App\Models\Concerns;

/**
 * A row that holds one exercise and its targets, in a plan's workout or in a
 * session, and can be given another exercise.
 */
trait SwapsExercise
{
    /**
     * Put another exercise on this row. Its place, sets, reps and rest stay.
     * The weight goes: it was typed for the exercise that leaves, and the
     * first workout would open the new one on it.
     */
    public function swapTo(int $exerciseId): void
    {
        if ($exerciseId === (int) $this->exercise_id) {
            return;
        }

        $this->update(['exercise_id' => $exerciseId, 'target_weight' => 0]);
    }
}
