<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * One step of the First Workout ladder, as an email: the first workout that is
 * waiting, by name, and how to start it. On the day before a Signup Trial ends
 * it says that instead of its usual step. Partner-branded like the others.
 *
 * It never sells: no price and no word about subscribing. That is what keeps it
 * a reminder about the user's own plan rather than marketing, which the privacy
 * policy promises to send only to people who asked for it.
 */
class FirstWorkoutMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  non-empty-list<string>  $exercises
     */
    public function __construct(
        public User $user,
        public int $step,
        public string $workout,
        public array $exercises,
        public bool $trialEndsTomorrow,
        public string $unsubscribeUrl,
        public string $appUrl,
    ) {
        $this->to($user->email, $user->name);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.first-workout',
            text: 'emails.first-workout-text',
            with: [
                'subject' => $this->subjectLine(),
                'lead' => $this->lead(),
                'follow' => $this->copy('follow'),
                'contents' => implode(', ', $this->exercises),
                'button' => __('notifications.first_workout.button'),
                'unsubscribe' => __('notifications.first_workout.unsubscribe'),
            ],
        );
    }

    public function subjectLine(): string
    {
        return $this->copy('subject');
    }

    public function lead(): string
    {
        return $this->copy('lead');
    }

    private function copy(string $line): string
    {
        $message = $this->trialEndsTomorrow ? 'trial_ends' : $this->step;

        return __("notifications.first_workout.{$message}.{$line}", [
            'workout' => $this->workout,
            'exercise' => $this->exercises[0],
        ]);
    }
}
