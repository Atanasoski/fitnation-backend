<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\HeardFrom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Where did you hear about us?": one optional answer, saved with the rest of
 * onboarding. The app asks only a user whose /user says `heard_from: null`.
 */
class HeardFromTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_who_was_never_asked_reads_null(): void
    {
        $response = $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/user')->assertOk();

        $this->assertArrayHasKey('heard_from', $response->json('user'));
        $this->assertNull($response->json('user.heard_from'));
    }

    public function test_the_answer_is_saved_with_the_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/profile', ['name' => 'Alex', 'heard_from' => 'tiktok'])
            ->assertOk()
            ->assertJsonPath('user.heard_from', 'tiktok');

        $this->assertSame(HeardFrom::TikTok, $user->fresh()->heard_from);
    }

    public function test_leaving_it_out_keeps_the_answer(): void
    {
        $user = User::factory()->create(['heard_from' => HeardFrom::Friend]);

        $this->actingAs($user, 'sanctum')->putJson('/api/profile', ['name' => 'Alex'])->assertOk();

        $this->assertSame(HeardFrom::Friend, $user->fresh()->heard_from);
    }

    /** A newer app may offer an option this server doesn't know: never fail the whole save over it. */
    public function test_an_unknown_answer_is_kept_as_other_and_the_rest_is_still_saved(): void
    {
        foreach (['podcast', '', 7, ['instagram']] as $unknown) {
            $user = User::factory()->create();

            $this->actingAs($user, 'sanctum')
                ->putJson('/api/profile', ['name' => 'Alex', 'heard_from' => $unknown])
                ->assertOk();

            $this->assertSame('Alex', $user->fresh()->name);
            $this->assertContains($user->fresh()->heard_from, [HeardFrom::Other, null]);
        }
    }

    /** The app's list (packages/shared, HEARD_FROM_OPTIONS) has a test naming the same ten. */
    public function test_the_answers_are_the_ones_the_app_offers(): void
    {
        $this->assertEqualsCanonicalizing(
            ['instagram', 'facebook', 'tiktok', 'youtube', 'google', 'app_store', 'chatgpt', 'friend', 'gym', 'other'],
            array_column(HeardFrom::cases(), 'value'),
        );
    }
}
