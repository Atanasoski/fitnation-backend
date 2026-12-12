<?php

namespace Tests\Feature\Nutrition;

use App\Enums\FitnessGoal;
use App\Enums\Gender;
use App\Enums\UnitSystem;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /nutrition/open (issue #160): the member's one-time login link to
 * Deficit, with Deficit faked. Deficit's side of the contract is its
 * POST /api/v1/fitnation/logins.
 */
class OpenNutritionTest extends TestCase
{
    use RefreshDatabase;

    private const LOGINS = 'https://deficit.test/api/v1/fitnation/logins';

    private const LINK = 'https://deficit.test/fitnation/login?code=one-time-code';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.deficit.url' => 'https://deficit.test',
            'services.deficit.secret' => 'shared-secret',
        ]);
    }

    public function test_answers_deficits_one_time_link_for_the_member(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => ['url' => self::LINK]], 201)]);
        $user = $this->member();

        $response = $this->open($user);

        $response->assertOk()->assertExactJson(['url' => self::LINK]);

        Http::assertSentCount(1);
        $request = $this->sentRequest();
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::LOGINS, $request->url());
        $this->assertSame(['Bearer shared-secret'], $request->header('Authorization'));
        $this->assertSame([
            'fitnation_user_id' => $user->id,
            'name' => 'Ana Petrova',
            'email' => 'ana@example.com',
            'profile' => [
                'gender' => 'female',
                'height_cm' => 168,
                'weight_kg' => 64.35,
                'fitness_goal' => 'fat_loss',
                'workout_minutes' => 45,
            ],
        ], $request->data());
    }

    public function test_sends_the_stored_centimetres_and_kilograms_for_an_imperial_member(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => ['url' => self::LINK]], 201)]);
        $user = $this->member(['unit_system' => UnitSystem::Imperial, 'height' => 183, 'weight' => 90.72]);

        $this->open($user)->assertOk();

        $this->assertSame(183, $this->sentRequest()['profile']['height_cm']);
        $this->assertSame(90.72, $this->sentRequest()['profile']['weight_kg']);
    }

    public function test_sends_member_as_the_name_of_an_account_without_one(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => ['url' => self::LINK]], 201)]);
        $user = $this->member();
        $user->update(['name' => '']);

        $this->open($user)->assertOk();

        $this->assertSame('Member', $this->sentRequest()['name']);
    }

    public function test_sends_an_empty_profile_for_a_member_without_one(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => ['url' => self::LINK]], 201)]);
        $user = User::factory()->entitled()->create(['partner_id' => Partner::factory()->withNutrition()->create()->id]);
        $user->profile()->delete();

        $this->open($user)->assertOk();

        $this->assertSame([
            'gender' => null,
            'height_cm' => null,
            'weight_kg' => null,
            'fitness_goal' => null,
            'workout_minutes' => null,
        ], $this->sentRequest()['profile']);
    }

    public function test_returns_403_without_asking_deficit_when_the_member_cannot_open_it(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $user = User::factory()->entitled()->create(['partner_id' => Partner::factory()->create()->id]);

        $response = $this->open($user);

        $response->assertForbidden()->assertJsonPath('code', 'nutrition_unavailable');
        Http::assertNothingSent();
    }

    public function test_returns_the_paywalls_403_to_a_member_without_access(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $user = User::factory()->create();

        $response = $this->open($user);

        $response->assertForbidden()->assertJsonPath('code', 'subscription_required');
        Http::assertNothingSent();
    }

    public function test_returns_401_when_logged_out(): void
    {
        $this->postJson('/api/nutrition/open')->assertUnauthorized();
    }

    public function test_returns_503_and_logs_when_deficit_refuses_the_email(): void
    {
        Log::spy();
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['message' => 'This email already has a Deficit account.'], 409)]);
        $user = $this->member();

        $response = $this->open($user);

        $response->assertServiceUnavailable()
            ->assertExactJson(['message' => "Nutrition isn't available right now.", 'code' => 'nutrition_failed']);
        Log::shouldHaveReceived('error')->once()->with('Nutrition: Deficit answered no login link', [
            'user_id' => $user->id,
            'status' => 409,
            'message' => 'This email already has a Deficit account.',
        ]);
    }

    public function test_returns_503_when_deficit_answers_a_server_error(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['message' => 'Server Error'], 500)]);

        $this->open($this->member())->assertServiceUnavailable()->assertJsonPath('code', 'nutrition_failed');
    }

    public function test_returns_503_when_deficit_answers_201_without_a_link(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => []], 201)]);

        $this->open($this->member())->assertServiceUnavailable()->assertJsonPath('code', 'nutrition_failed');
    }

    public function test_returns_503_and_logs_when_deficit_cannot_be_reached(): void
    {
        Log::spy();
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::failedConnection()]);
        $user = $this->member();

        $this->open($user)->assertServiceUnavailable()->assertJsonPath('code', 'nutrition_failed');

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'Nutrition: Deficit unreachable' && $context['user_id'] === $user->id);
    }

    public function test_returns_503_and_logs_without_asking_deficit_when_the_link_is_not_configured(): void
    {
        Log::spy();
        Http::preventStrayRequests();
        Http::fake();
        $user = $this->member();
        config(['services.deficit.secret' => null]);

        $this->open($user)->assertServiceUnavailable()->assertJsonPath('code', 'nutrition_failed');

        Http::assertNothingSent();
        Log::shouldHaveReceived('error')->once()->with('Nutrition: DEFICIT_URL or NUTRITION_LINK_SECRET is not set', ['user_id' => $user->id]);
    }

    public function test_is_throttled_to_ten_a_minute_per_member(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::LOGINS => Http::response(['data' => ['url' => self::LINK]], 201)]);
        $user = $this->member();
        $other = User::factory()->entitled()->create(['partner_id' => $user->partner_id]);

        for ($i = 0; $i < 10; $i++) {
            $this->open($user)->assertOk();
        }

        $this->open($user)->assertTooManyRequests();
        $this->open($other)->assertOk();
    }

    /**
     * A member with access, of a partner with Nutrition on, and with a known
     * profile; $profile overrides it.
     *
     * @param  array<string, mixed>  $profile
     */
    private function member(array $profile = []): User
    {
        $user = User::factory()->entitled()->create([
            'name' => 'Ana Petrova',
            'email' => 'ana@example.com',
            'partner_id' => Partner::factory()->withNutrition()->create()->id,
        ]);
        $user->profile->update([
            'gender' => Gender::Female,
            'height' => 168,
            'weight' => 64.35,
            'fitness_goal' => FitnessGoal::FatLoss,
            'workout_duration_minutes' => 45,
            'unit_system' => UnitSystem::Metric,
            ...$profile,
        ]);

        return $user;
    }

    private function open(User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/nutrition/open');
    }

    private function sentRequest(): Request
    {
        return Http::recorded()->sole()[0];
    }
}
