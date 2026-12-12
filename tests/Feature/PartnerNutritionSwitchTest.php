<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Nutrition switch (issue #163): an admin turns Nutrition on or off per
 * partner on the partner form, with no deploy. Who it shows to is
 * NutritionAccessTest.
 */
class PartnerNutritionSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_turns_nutrition_on_for_a_partner_on_the_edit_form_and_off_again(): void
    {
        $partner = Partner::factory()->create(['slug' => 'iron-temple']);

        $this->actingAs($this->admin())
            ->put('/partners/iron-temple', $this->form(['nutrition_enabled' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertTrue($partner->refresh()->nutrition_enabled);

        // An unticked box posts only the hidden "0".
        $this->actingAs($this->admin())
            ->put('/partners/iron-temple', $this->form(['nutrition_enabled' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($partner->refresh()->nutrition_enabled);
    }

    public function test_a_new_partner_can_start_with_nutrition_on(): void
    {
        $this->actingAs($this->admin())
            ->post('/partners', $this->form(['nutrition_enabled' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Partner::where('slug', 'iron-temple')->firstOrFail()->nutrition_enabled);
    }

    /** Off unless an admin ticks it, so nobody sees Nutrition by accident. */
    public function test_a_new_partner_starts_with_nutrition_off_when_the_form_leaves_it_out(): void
    {
        $this->actingAs($this->admin())
            ->post('/partners', $this->form())
            ->assertSessionHasNoErrors();

        $this->assertFalse(Partner::where('slug', 'iron-temple')->firstOrFail()->nutrition_enabled);
    }

    public function test_only_on_or_off_is_accepted(): void
    {
        $partner = Partner::factory()->withNutrition()->create(['slug' => 'iron-temple']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/partners/iron-temple', $this->form(['nutrition_enabled' => 'yes']))
            ->assertSessionHasErrors(['nutrition_enabled' => 'The nutrition enabled field must be true or false.']);
        $this->actingAs($admin)
            ->post('/partners', $this->form(['slug' => 'lift-club', 'nutrition_enabled' => 'yes']))
            ->assertSessionHasErrors(['nutrition_enabled' => 'The nutrition enabled field must be true or false.']);

        $this->assertTrue($partner->refresh()->nutrition_enabled);
        $this->assertFalse(Partner::where('slug', 'lift-club')->exists());
    }

    public function test_the_edit_form_shows_the_switch_ticked_only_while_nutrition_is_on(): void
    {
        Partner::factory()->withNutrition()->create(['slug' => 'iron-temple']);
        Partner::factory()->create(['slug' => 'lift-club']);

        $this->actingAs($this->admin())
            ->get('/partners/iron-temple/edit')
            ->assertOk()
            ->assertSeeInOrder(['Paywall discount', 'Nutrition', 'Show Nutrition in the app'])
            ->assertSee('name="nutrition_enabled" value="1" checked', escape: false);

        $this->actingAs($this->admin())
            ->get('/partners/lift-club/edit')
            ->assertOk()
            ->assertSee('name="nutrition_enabled" value="1"', escape: false)
            ->assertDontSee('name="nutrition_enabled" value="1" checked', escape: false);
    }

    public function test_the_partner_page_shows_whether_nutrition_is_on(): void
    {
        Partner::factory()->withNutrition()->create(['slug' => 'iron-temple']);
        Partner::factory()->create(['slug' => 'lift-club']);

        $this->actingAs($this->admin())
            ->get('/admin/partners/iron-temple')
            ->assertOk()
            ->assertSeeInOrder(['Paywall discount', 'Nutrition:', 'On']);

        $this->actingAs($this->admin())
            ->get('/admin/partners/lift-club')
            ->assertOk()
            ->assertSeeInOrder(['Paywall discount', 'Nutrition:', 'Off']);
    }

    /**
     * What the partner form posts, without the Nutrition box unless an
     * override adds it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Iron Temple',
            'slug' => 'iron-temple',
            'domain' => '',
            'is_active' => '1',
            'paywall_discount_tier' => '',
            'primary_color' => '#aabbcc',
            'secondary_color' => '#ddeeff',
            'primary_color_dark' => '#123456',
            'secondary_color_dark' => '#654321',
        ];
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin'])->id);

        return $user;
    }
}
