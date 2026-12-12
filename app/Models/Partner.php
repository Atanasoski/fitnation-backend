<?php

namespace App\Models;

use App\Enums\PartnerKind;
use App\Enums\PartnerPlan;
use App\Enums\PaywallDiscountTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Partner extends Model
{
    use HasFactory;

    public const HOUSE_CANNOT_BE_DEACTIVATED = 'The House Partner cannot be deactivated.';

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'is_active',
        'paywall_discount_tier',
        'plan',
        'plan_expires_at',
        'geo_prompt_enabled',
        'benefits',
        'nutrition_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'geo_prompt_enabled' => 'boolean',
            'nutrition_enabled' => 'boolean',
            'benefits' => 'array',
            'plan' => PartnerPlan::class,
            'plan_expires_at' => 'datetime',
            'paywall_discount_tier' => PaywallDiscountTier::class,
        ];
    }

    /**
     * The House Partner's id: Fit Nation itself, where everyone who joins
     * without a gym belongs.
     */
    public static function houseId(): int
    {
        return (int) config('partners.house_partner_id');
    }

    /**
     * The House Partner before every other partner; chain an order after it.
     *
     * @param  Builder<Partner>  $query
     * @return Builder<Partner>
     */
    public function scopeHouseFirst(Builder $query): Builder
    {
        return $query->orderByRaw('partners.id = ? desc', [self::houseId()]);
    }

    public function isHouse(): bool
    {
        return $this->getKey() === self::houseId();
    }

    /**
     * Every signup without a gym lands on the House Partner; deactivating it
     * would turn every one of them away. Both the Partners page and the edit
     * form check this before writing is_active = false.
     */
    public function canBeDeactivated(): bool
    {
        return ! $this->isHouse();
    }

    /**
     * Whether a Gym Join may land on this Partner: an active gym with the
     * Join Prompt enabled. Never the House Partner — accepting it would be
     * a way back out of a gym, which ADR 0006 rules out.
     */
    public function acceptsJoins(): bool
    {
        return ! $this->isHouse() && $this->is_active && $this->geo_prompt_enabled;
    }

    /**
     * House if this is the configured House Partner, Sponsoring if it is an
     * active partner on the sponsor plan (whether or not the sponsorship has
     * run out; who actually sponsors today is isSponsoringMembers()), else
     * plain. A deactivated partner sponsors no one, so it is never called a
     * Sponsoring Partner (CONTEXT.md).
     */
    public function kind(): PartnerKind
    {
        return match (true) {
            $this->isHouse() => PartnerKind::House,
            $this->is_active && $this->plan === PartnerPlan::Sponsor => PartnerKind::Sponsoring,
            default => PartnerKind::Plain,
        };
    }

    /**
     * Active Sponsoring Partners whose sponsorship runs out after now and
     * within $days days. A deactivated partner sponsors no one, so it has
     * nothing left to run out.
     */
    public function scopeSponsorshipExpiringWithin(Builder $query, int $days): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('plan', PartnerPlan::Sponsor)
            ->where('plan_expires_at', '>', now())
            ->where('plan_expires_at', '<=', now()->addDays($days));
    }

    /**
     * An active Sponsoring Partner whose sponsorship has not run out: its
     * members have access without a subscription. A deactivated partner
     * sponsors no one, whatever its plan. scopeSponsoringMembers() is the same
     * rule in SQL; keep the two together.
     */
    public function isSponsoringMembers(): bool
    {
        return $this->is_active
            && $this->plan === PartnerPlan::Sponsor
            && ($this->plan_expires_at === null || $this->plan_expires_at > now());
    }

    /**
     * @param  Builder<Partner>  $query
     * @return Builder<Partner>
     */
    public function scopeSponsoringMembers(Builder $query): Builder
    {
        return $query
            ->where('partners.is_active', true)
            ->where('partners.plan', PartnerPlan::Sponsor)
            ->where(fn (Builder $q) => $q
                ->whereNull('partners.plan_expires_at')
                ->orWhere('partners.plan_expires_at', '>', now()));
    }

    /**
     * The RevenueCat offering this partner's members see on the paywall, e.g.
     * "discount-30"; null for the standard one (GLOSSARY: Paywall Discount).
     * A deactivated partner discounts no one, whatever its tier.
     */
    public function paywallOfferingId(): ?string
    {
        return $this->is_active ? $this->paywall_discount_tier?->offeringId() : null;
    }

    /**
     * Whether this partner's members see Nutrition in the app, if they also
     * have access (NutritionAccess). An admin turns it on per partner; the
     * House Partner's switch covers everyone who joined without a gym. A
     * deactivated partner gives its members nothing, like the paywall discount.
     */
    public function offersNutrition(): bool
    {
        return $this->is_active && $this->nutrition_enabled;
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Get the identity for the partner.
     */
    public function identity(): HasOne
    {
        return $this->hasOne(PartnerIdentity::class);
    }

    /**
     * Get the users for the partner.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the plans for the partner (library plans).
     */
    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    /**
     * Relationship: Partner belongs to many Exercises (many-to-many)
     */
    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'partner_exercises', 'partner_id', 'exercise_id')
            ->withPivot(['description', 'image', 'video'])
            ->withTimestamps();
    }

    /**
     * The partner's Stations: curated spots on its gym floor (see GLOSSARY).
     */
    public function stations(): HasMany
    {
        return $this->hasMany(Station::class);
    }

    /**
     * The partner's Gym Locations: the points-with-radius where its gyms are
     * (see GLOSSARY). The Join Prompt only fires inside one of these.
     */
    public function gymLocations(): HasMany
    {
        return $this->hasMany(GymLocation::class);
    }

    /**
     * Customers' Join Prompt dismissals of this partner: permanent declines
     * and 24-hour snoozes (see GLOSSARY: Join Prompt).
     */
    public function joinPromptDismissals(): HasMany
    {
        return $this->hasMany(JoinPromptDismissal::class);
    }

    /**
     * Make the partner's Gym Locations exactly the given rows: rows with an id
     * update that location, rows without one are created, and locations the
     * admin removed from the form are deleted. Ids that don't belong to this
     * partner are ignored and their rows created fresh.
     *
     * @param  array<int, array{id?: int|string|null, label: string, latitude: float|string, longitude: float|string, radius_m?: int|string|null}>  $rows
     */
    public function syncGymLocations(array $rows): void
    {
        $existing = $this->gymLocations()->get()->keyBy('id');
        $kept = [];

        foreach ($rows as $row) {
            $location = $existing->get($row['id'] ?? null);
            $values = [
                'label' => $row['label'],
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'radius_m' => $row['radius_m'] ?? GymLocation::DEFAULT_RADIUS_M,
            ];

            if ($location) {
                $location->update($values);
                $kept[] = $location->id;
            } else {
                $kept[] = $this->gymLocations()->create($values)->id;
            }
        }

        $this->gymLocations()->whereNotIn('id', $kept)->delete();
    }

    /**
     * Sync every available exercise to this partner (Archived Exercises are left out).
     * This creates pivot rows with null override values, which will fall back to exercise defaults.
     */
    public function syncDefaultExercises(): void
    {
        $defaultExercises = Exercise::available()->pluck('id');

        $pivotData = $defaultExercises->mapWithKeys(function ($exerciseId) {
            return [$exerciseId => [
                'description' => null,
                'image' => null,
                'video' => null,
            ]];
        })->toArray();

        $this->exercises()->syncWithoutDetaching($pivotData);
    }

    /**
     * Check if the partner can be deleted.
     */
    public function canBeDeleted(): bool
    {
        return $this->users()->count() === 0;
    }
}
