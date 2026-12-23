<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Entitlement;
use App\Enums\PaywallDiscountTier;
use App\Enums\TrialGroup;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Trial Test (CONTEXT.md): some new customers start with the store's free
 * trial, sold right after onboarding, instead of our Signup Trial. Off by
 * default, and then nothing here changes for anyone.
 */
class TrialTestTest extends TestCase
{
    use RefreshDatabase;

    private Partner $house;

    protected function setUp(): void
    {
        parent::setUp();

        $this->house = Partner::factory()->create(['name' => 'Fit Nation']);
        config([
            'partners.house_partner_id' => $this->house->id,
            'subscriptions.enforced' => true,
            'subscriptions.signup_trial_days' => 7,
        ]);
    }

    public function test_while_it_is_off_a_new_customer_gets_the_signup_trial_and_the_standard_plans(): void
    {
        $user = $this->register($this->house);

        $this->assertNull($user->trial_group);
        $this->assertTrue($user->startSignupTrial());
        $this->assertStartsWith($user, days: 7, offering: null);
    }

    public function test_the_store_half_gets_no_signup_trial_and_is_sold_the_plans_with_a_store_trial(): void
    {
        config(['subscriptions.store_trial_percent' => 100]);

        $user = $this->register($this->house);

        $this->assertSame(TrialGroup::StoreTrial, $user->trial_group);
        // The app promises free days while it builds the plan, so it has to read 0 before that.
        $this->assertStartsWith($user, days: 0, offering: 'store-trial');
        $this->assertFalse($user->startSignupTrial());
        $this->assertFalse($user->fresh()->hasAppAccess());
    }

    public function test_the_other_half_starts_like_everyone_does_today(): void
    {
        config(['subscriptions.store_trial_percent' => 50]);
        $user = User::factory()->create(['partner_id' => $this->house->id, 'trial_group' => TrialGroup::FreeWeek]);

        $this->assertStartsWith($user, days: 7, offering: null);
        $this->assertTrue($user->startSignupTrial());
    }

    public function test_at_fifty_percent_new_customers_land_in_both_halves(): void
    {
        config(['subscriptions.store_trial_percent' => 50]);

        $drawn = collect(range(1, 400))->countBy(fn () => TrialGroup::forNewAccount($this->house->id)->value);

        $this->assertEqualsWithDelta(200, $drawn['store_trial'], 80);
        $this->assertSame(400, $drawn->sum());
    }

    public function test_a_gym_signup_is_never_in_the_test(): void
    {
        config(['subscriptions.store_trial_percent' => 100]);

        $user = $this->register(Partner::factory()->create());

        $this->assertNull($user->trial_group);
        $this->assertStartsWith($user, days: 7, offering: null);
    }

    public function test_whoever_joins_a_gym_gets_what_its_members_get(): void
    {
        config(['subscriptions.store_trial_percent' => 50]);
        $gym = Partner::factory()->create(['paywall_discount_tier' => PaywallDiscountTier::Thirty]);
        $user = User::factory()->create(['partner_id' => $gym->id, 'trial_group' => TrialGroup::StoreTrial]);

        $this->assertStartsWith($user, days: 7, offering: 'discount-30');
    }

    public function test_switching_it_off_gives_the_store_half_the_signup_trial_too(): void
    {
        config(['subscriptions.store_trial_percent' => 0]);
        $user = User::factory()->create(['partner_id' => $this->house->id, 'trial_group' => TrialGroup::StoreTrial]);

        $this->assertStartsWith($user, days: 7, offering: null);
        $this->assertTrue($user->startSignupTrial());
        // Which half they were in is kept, for reading the results.
        $this->assertSame(TrialGroup::StoreTrial, $user->fresh()->trial_group);
    }

    /** An unlisted product would take the money and grant nothing. */
    public function test_every_product_with_a_store_trial_grants_access_however_it_is_spelled(): void
    {
        $products = [
            'com.fitnation.app.premium.trial.monthly', 'com.fitnation.app.premium.trial.yearly',
            'com.fitnation.app.trial.monthly:monthly', 'com.fitnation.app.trial.yearly:yearly',
            'com.fitnation.app.trial.monthly', 'com.fitnation.app.trial.yearly',
        ];

        foreach ($products as $product) {
            $this->assertSame([Entitlement::AppAccess], config('entitlements')[$product] ?? null, $product);
        }
    }

    private function register(Partner $partner): User
    {
        $this->postJson('/api/register', [
            'email' => 'new@example.com',
            'password' => 'password123',
            'partner_id' => $partner->id,
        ])->assertCreated();

        return User::where('email', 'new@example.com')->firstOrFail();
    }

    private function assertStartsWith(User $user, int $days, ?string $offering): void
    {
        $this->actingAs($user->fresh(), 'sanctum')
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.subscription.signup_trial_days', $days)
            ->assertJsonPath('user.partner.paywall_offering_id', $offering);
    }
}
