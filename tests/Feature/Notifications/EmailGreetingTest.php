<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\UnfinishedAccountNudge;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every email greets by name, and people without one with a plain "Hello!".
 * Signing up by email leaves the name empty, so "Hello, !" was the first line
 * of the first email most of them ever got.
 */
class EmailGreetingTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('names')]
    public function test_an_email_greets_the_user(string $name, string $greeting): void
    {
        $user = User::factory()->create(['name' => $name, 'onboarding_completed_at' => null]);

        $user->notify(new VerifyEmail);
        $user->notify(new UnfinishedAccountNudge(1, 'not_onboarded'));

        foreach (Mail::mailer()->getSymfonyTransport()->messages() as $sent) {
            $mail = $sent->getOriginalMessage();
            $this->assertStringContainsString('<p class="greeting">'.e($greeting).'</p>', $mail->getHtmlBody());
            $this->assertStringContainsString($greeting, $mail->getTextBody());
            $this->assertStringNotContainsString('Hello, !', $mail->getHtmlBody());
        }
    }

    /** @return array<string, array{string, string}> */
    public static function names(): array
    {
        return [
            'a name' => ['Alex', 'Hello, Alex!'],
            'a name with a sign in it' => ["D'Arcy", "Hello, D'Arcy!"],
            'signed up by email' => ['', 'Hello!'],
            'a social sign-in that gave none' => ['Member', 'Hello!'],
        ];
    }
}
