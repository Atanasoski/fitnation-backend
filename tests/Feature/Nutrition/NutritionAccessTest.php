<?php

namespace Tests\Feature\Nutrition;

use App\Enums\AccessSource;
use App\Enums\FreeAccessKind;
use App\Models\Partner;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who may open Nutrition, as GET /user reports it in `nutrition` (issue #160):
 * testers first, and either way only a user whose Access Source is not None.
 */
class NutritionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tester_with_access_can_open_it(): void
    {
        $user = User::factory()->entitled()->create();
        config(['nutrition.testers' => [$user->id]]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', true);
    }

    public function test_a_user_who_is_not_a_tester_cannot_open_it_while_it_is_open_to_testers(): void
    {
        $tester = User::factory()->entitled()->create();
        $user = User::factory()->entitled()->create();
        config(['nutrition.testers' => [$tester->id]]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    public function test_a_tester_without_access_cannot_open_it(): void
    {
        $user = User::factory()->create();
        config(['nutrition.testers' => [$user->id]]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    public function test_open_to_everyone_lets_in_a_user_who_is_not_a_tester(): void
    {
        $user = User::factory()->entitled()->create();
        config(['nutrition.open_to' => 'everyone', 'nutrition.testers' => []]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', true);
    }

    public function test_any_other_open_to_value_counts_as_testers_only(): void
    {
        $user = User::factory()->entitled()->create();
        config(['nutrition.open_to' => 'Everyone', 'nutrition.testers' => []]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    /**
     * @return array<string, array{0: AccessSource}>
     */
    public static function sourcesWithAccess(): array
    {
        $sources = array_filter(AccessSource::cases(), fn (AccessSource $source) => $source !== AccessSource::None);

        return array_combine(
            array_map(fn (AccessSource $source) => $source->value, $sources),
            array_map(fn (AccessSource $source) => [$source], $sources),
        );
    }

    #[DataProvider('sourcesWithAccess')]
    public function test_every_access_source_but_none_can_open_it(AccessSource $source): void
    {
        $user = $this->userWhoseSourceIs($source);
        config(['nutrition.open_to' => 'everyone']);

        $this->nutritionOf($user)
            ->assertJsonPath('user.subscription.access_source', $source->value)
            ->assertJsonPath('user.nutrition', true);
    }

    public function test_a_user_with_no_access_cannot_open_it_even_while_the_paywall_is_off(): void
    {
        $user = User::factory()->create();
        config(['nutrition.open_to' => 'everyone', 'subscriptions.enforced' => false]);

        $this->nutritionOf($user)
            ->assertJsonPath('user.entitlements', ['app_access'])
            ->assertJsonPath('user.subscription.access_source', 'none')
            ->assertJsonPath('user.nutrition', false);
    }

    public function test_an_access_source_left_out_of_the_list_cannot_open_it(): void
    {
        $user = $this->userWhoseSourceIs(AccessSource::Sponsored);
        config([
            'nutrition.open_to' => 'everyone',
            'nutrition.access_sources' => [AccessSource::Subscribed, AccessSource::Complimentary],
        ]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    private function nutritionOf(User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/user')->assertOk();
    }

    private function userWhoseSourceIs(AccessSource $source): User
    {
        $user = User::factory()->create();
        $subscription = fn (string $state) => Subscription::factory()->{$state}()->create(['user_id' => $user->id]);

        match ($source) {
            AccessSource::Subscribed => Subscription::factory()->create(['user_id' => $user->id]),
            AccessSource::Trial => $subscription('trial'),
            AccessSource::Cancelled => $subscription('cancelled'),
            AccessSource::BillingIssue => $subscription('billingIssue'),
            AccessSource::Paused => $subscription('paused'),
            AccessSource::Sponsored => $user->update(['partner_id' => Partner::factory()->sponsor()->create()->id]),
            AccessSource::SignupTrial => $user->grantFreeAccess(FreeAccessKind::SignupTrial, now()->addDays(7)),
            AccessSource::Complimentary => $user->grantFreeAccess(FreeAccessKind::Complimentary, now()->addDays(7)),
            AccessSource::None => null,
        };

        return $user;
    }
}
