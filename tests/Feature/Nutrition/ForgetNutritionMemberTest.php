<?php

namespace Tests\Feature\Nutrition;

use App\Jobs\ForgetNutritionMember;
use App\Services\Nutrition\DeficitUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * The job that tells Deficit a user deleted their account (issue #160), with
 * Deficit faked. Deficit's side of the contract is its
 * DELETE /api/v1/fitnation/members/{fitnation_user_id}.
 */
class ForgetNutritionMemberTest extends TestCase
{
    private const MEMBER = 'https://deficit.test/api/v1/fitnation/members/42';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.deficit.url' => 'https://deficit.test', 'services.deficit.secret' => 'shared-secret']);
    }

    public function test_tells_deficit_with_the_shared_secret(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::MEMBER => Http::response(null, 204)]);

        (new ForgetNutritionMember(42))->handle();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === self::MEMBER
            && $request->header('Authorization') === ['Bearer shared-secret']);
    }

    public function test_fails_and_logs_when_deficit_answers_an_error_so_the_queue_tries_again(): void
    {
        Log::spy();
        Http::preventStrayRequests();
        Http::fake([self::MEMBER => Http::response(['message' => 'Server Error'], 500)]);

        $this->assertThrows(fn () => (new ForgetNutritionMember(42))->handle(), DeficitUnavailable::class);

        Log::shouldHaveReceived('error')->once()->with('Nutrition: Deficit did not forget a deleted account', [
            'user_id' => 42,
            'status' => 500,
            'message' => 'Server Error',
        ]);
    }

    public function test_fails_when_deficit_cannot_be_reached(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::MEMBER => Http::failedConnection()]);

        $this->assertThrows(fn () => (new ForgetNutritionMember(42))->handle(), DeficitUnavailable::class);
    }

    public function test_tries_five_times_with_growing_waits(): void
    {
        $job = new ForgetNutritionMember(42);

        $this->assertSame(5, $job->tries);
        $this->assertSame([60, 300, 900, 3600], $job->backoff());
    }

    public function test_logs_when_it_gives_up(): void
    {
        Log::spy();

        (new ForgetNutritionMember(42))->failed(new RuntimeException('Deficit is down'));

        Log::shouldHaveReceived('error')->once()->with('Nutrition: gave up telling Deficit about a deleted account', ['user_id' => 42]);
    }
}
