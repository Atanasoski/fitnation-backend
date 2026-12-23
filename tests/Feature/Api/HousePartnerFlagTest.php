<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Partner payloads the mobile app consumes carry an `is_house` flag derived
 * from Partner::isHouse() (issue #95), so clients never hardcode the House
 * Partner's id (GLOSSARY: House Partner). On a user's own partner it also
 * decides whether their app offers the Join Prompt, so there it is left out
 * for House customers while the Join Prompt is switched off.
 */
class HousePartnerFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_house_customer_sees_is_house_true_while_the_join_prompt_is_on(): void
    {
        config(['partners.join_prompt_enabled' => true]);
        $customer = $this->houseCustomer();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.partner.is_house', true);
    }

    /**
     * Without the key, every app version so far offers no gym and never asks
     * for the location. `false` would be wrong too: it tells the app the
     * customer trains at a gym.
     */
    public function test_with_the_join_prompt_off_a_house_customers_payload_has_no_flag(): void
    {
        $partner = $this->actingAs($this->houseCustomer(), 'sanctum')
            ->getJson('/api/user')
            ->assertOk()
            ->json('user.partner');

        $this->assertArrayNotHasKey('is_house', $partner);
        $this->assertSame('Fit Nation', $partner['name']);
        $this->assertArrayHasKey('paywall_offering_id', $partner);
    }

    public function test_a_gym_member_sees_is_house_false_on_their_partner_payload(): void
    {
        $this->houseCustomer(); // establishes which Partner is the House
        $gym = Partner::factory()->create(['is_active' => true]);
        $member = User::factory()->create(['partner_id' => $gym->id]);

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.partner.is_house', false);
    }

    public function test_the_flag_flips_to_false_in_the_gym_join_response(): void
    {
        $customer = $this->houseCustomer();
        $gym = Partner::factory()->create([
            'is_active' => true,
            'geo_prompt_enabled' => true,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/me/partner', ['partner_id' => $gym->id])
            ->assertOk()
            ->assertJsonPath('user.partner.id', $gym->id)
            ->assertJsonPath('user.partner.is_house', false);
    }

    public function test_the_branding_payload_carries_the_flag_for_house_and_gym_partners(): void
    {
        $house = $this->houseCustomer()->partner;
        $gym = Partner::factory()->create(['is_active' => true]);

        $this->getJson("/api/partners/{$house->slug}/branding")
            ->assertOk()
            ->assertJsonPath('data.is_house', true);

        $this->getJson("/api/partners/{$gym->slug}/branding")
            ->assertOk()
            ->assertJsonPath('data.is_house', false);
    }

    /** A customer on the House Partner: Fit Nation itself. */
    private function houseCustomer(): User
    {
        $house = Partner::factory()->create(['name' => 'Fit Nation']);
        config(['partners.house_partner_id' => $house->id]);

        return User::factory()->create(['partner_id' => $house->id]);
    }
}
