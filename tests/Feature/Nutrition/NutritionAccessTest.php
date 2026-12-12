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
 * Who may open Nutrition, as GET /user reports it in `nutrition` (issues #160
 * and #163): a user whose partner is active and has Nutrition on, and whose
 * Access Source is not None.
 */
class NutritionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_of_a_partner_with_nutrition_on_can_open_it(): void
    {
        $user = User::factory()->entitled()->create(['partner_id' => Partner::factory()->withNutrition()->create()->id]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', true);
    }

    public function test_a_member_of_a_partner_with_nutrition_off_cannot_open_it(): void
    {
        $user = User::factory()->entitled()->create(['partner_id' => Partner::factory()->create()->id]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    /** Like the paywall discount: a deactivated partner gives its members nothing. */
    public function test_a_member_of_a_deactivated_partner_cannot_open_it_even_with_nutrition_on(): void
    {
        $user = User::factory()->entitled()->create(['partner_id' => Partner::factory()->inactive()->withNutrition()->create()->id]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    /** Only Fit Nation's admin accounts have no partner. */
    public function test_a_user_without_a_partner_can_open_it_while_the_house_partner_has_it_on(): void
    {
        config(['partners.house_partner_id' => Partner::factory()->withNutrition()->create()->id]);
        $user = User::factory()->entitled()->create();

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', true);
    }

    public function test_a_user_without_a_partner_cannot_open_it_while_the_house_partner_has_it_off(): void
    {
        config(['partners.house_partner_id' => Partner::factory()->create()->id]);
        $user = User::factory()->entitled()->create();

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

        $this->nutritionOf($user)
            ->assertJsonPath('user.subscription.access_source', $source->value)
            ->assertJsonPath('user.nutrition', true);
    }

    public function test_a_user_with_no_access_cannot_open_it_even_while_the_paywall_is_off(): void
    {
        $user = $this->userWhoseSourceIs(AccessSource::None);
        config(['subscriptions.enforced' => false]);

        $this->nutritionOf($user)
            ->assertJsonPath('user.entitlements', ['app_access'])
            ->assertJsonPath('user.subscription.access_source', 'none')
            ->assertJsonPath('user.nutrition', false);
    }

    public function test_an_access_source_left_out_of_the_list_cannot_open_it(): void
    {
        $user = $this->userWhoseSourceIs(AccessSource::Sponsored);
        config(['nutrition.access_sources' => [AccessSource::Subscribed, AccessSource::Complimentary]]);

        $this->nutritionOf($user)->assertJsonPath('user.nutrition', false);
    }

    private function nutritionOf(User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/user')->assertOk();
    }

    /**
     * A member of a partner with Nutrition on, whose Access Source is $source.
     */
    private function userWhoseSourceIs(AccessSource $source): User
    {
        $partner = $source === AccessSource::Sponsored
            ? Partner::factory()->sponsor()->withNutrition()->create()
            : Partner::factory()->withNutrition()->create();
        $user = User::factory()->create(['partner_id' => $partner->id]);
        $subscription = fn (string $state) => Subscription::factory()->{$state}()->create(['user_id' => $user->id]);

        match ($source) {
            AccessSource::Subscribed => Subscription::factory()->create(['user_id' => $user->id]),
            AccessSource::Trial => $subscription('trial'),
            AccessSource::Cancelled => $subscription('cancelled'),
            AccessSource::BillingIssue => $subscription('billingIssue'),
            AccessSource::Paused => $subscription('paused'),
            AccessSource::SignupTrial => $user->grantFreeAccess(FreeAccessKind::SignupTrial, now()->addDays(7)),
            AccessSource::Complimentary => $user->grantFreeAccess(FreeAccessKind::Complimentary, now()->addDays(7)),
            AccessSource::Sponsored, AccessSource::None => null,
        };

        return $user;
    }
}
