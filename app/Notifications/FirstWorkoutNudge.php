<?php

namespace App\Notifications;

use App\Mail\FirstWorkoutMail;
use App\Models\User;
use App\Services\Notifications\FirstWorkoutCandidate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * One step of the First Workout ladder (CONTEXT.md), by email.
 *
 * Email only: the phone already gets the Inactivity Nudge, and this one is for
 * reaching the people who said no to notifications too. The database row is the
 * sent record App\Services\Notifications\FirstWorkouts reads.
 */
class FirstWorkoutNudge extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The Notification Setting (CONTEXT.md) that gates this email; on by default.
     */
    public const SETTING = 'first_workout_email';

    /** What SETTING reads as when the user has never changed it. */
    public const DEFAULT = true;

    private ?FirstWorkoutMail $mail = null;

    /**
     * @param  string  $workout  the name of the workout waiting for them
     * @param  non-empty-list<string>  $exercises  what is in it, in order
     */
    public function __construct(
        public readonly int $step,
        public readonly string $workout,
        public readonly array $exercises,
        public readonly bool $trialEndsTomorrow = false,
    ) {}

    public static function for(FirstWorkoutCandidate $candidate): self
    {
        return new self(
            $candidate->step,
            $candidate->workout->name,
            $candidate->workout->exercises->pluck('name')->all(),
            $candidate->trialEndsTomorrow,
        );
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $mail = $this->toMail($notifiable);

        return [
            'step' => $this->step,
            'title' => $mail->subjectLine(),
            'body' => $mail->lead(),
            'url' => route('app.get'),
        ];
    }

    /**
     * Built once per send: the sent record and the mail say the same thing.
     */
    public function toMail(object $notifiable): FirstWorkoutMail
    {
        if ($this->mail?->user->is($notifiable)) {
            return $this->mail;
        }

        /** @var User $notifiable */
        $notifiable->loadMissing('partner.identity');

        return $this->mail = new FirstWorkoutMail(
            $notifiable,
            $this->step,
            $this->workout,
            $this->exercises,
            $this->trialEndsTomorrow,
            self::unsubscribeUrlFor($notifiable),
            route('app.get'),
        );
    }

    /**
     * The signed, non-expiring link that turns these emails off for the user.
     */
    public static function unsubscribeUrlFor(User $user): string
    {
        return URL::signedRoute('email.first-workout.unsubscribe', ['user' => $user->id]);
    }
}
