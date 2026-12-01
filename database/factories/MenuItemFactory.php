<?php

namespace Database\Factories;

use App\Enums\Diet;
use App\Enums\ItemAvailability;
use App\Enums\Locale;
use App\Enums\MenuItemKind;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Arr;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // The category brings the tenant with it. Letting the two be
        // chosen independently is exactly what MenuItemObserver refuses.
        $category = MenuCategory::factory();
        $english = Locale::English->value;

        return [
            'menu_category_id' => $category,
            'tenant_id' => fn (array $attributes): int => MenuCategory::query()
                ->whereKey($attributes['menu_category_id'])
                ->firstOrFail(['tenant_id'])->tenant_id,
            'name' => [$english => ucfirst(fake()->unique()->word()).' '.fake()->unique()->numberBetween(1, 9999)],
            'description' => [$english => fake()->sentence()],
            'price' => fake()->numberBetween(5000, 90000),
            // Most items carry neither: no offer, and the tenant's own
            // GST slab. Both are set by a state when a test is about them.
            'original_price' => null,
            'tax_rate' => null,
            'hsn_sac_code' => null,
            'kind' => MenuItemKind::Consumable,
            'diets' => [fake()->randomElement(Diet::cases())],
            'availability' => ItemAvailability::Available,
            'max_per_order' => null,
            'position' => fake()->numberBetween(0, 20),
        ];
    }

    /**
     * Put this item under an existing category, at either level, and its
     * tenant with it.
     */
    public function inCategory(MenuCategory $category): static
    {
        return $this->state(fn (array $attributes): array => [
            'menu_category_id' => $category->getKey(),
            'tenant_id' => $category->tenant_id,
        ]);
    }

    /**
     * Goods: no diet mark, taxed as goods rather than as something served.
     */
    public function goods(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => MenuItemKind::Goods,
            'diets' => null,
        ]);
    }

    /**
     * A service: no diet mark, and complimentary — a laundry pickup or a
     * wheelchair called for, not sold.
     */
    public function service(): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => MenuItemKind::Service,
            'diets' => null,
            'price' => 0,
        ]);
    }

    /**
     * The marks this item carries — `marked(Diet::Vegetarian, Diet::Vegan)`.
     */
    public function marked(Diet ...$diets): static
    {
        return $this->state(fn (array $attributes): array => [
            'diets' => $diets,
        ]);
    }

    /**
     * An item advertised with a higher price struck through beside it.
     */
    public function discounted(?int $compareAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'original_price' => $compareAt ?? Arr::integer($attributes, 'price') + 5000,
        ]);
    }

    /**
     * An item taxed at a rate of its own rather than the tenant's default.
     *
     * Basis points, as stored: 1800 is 18%.
     */
    public function taxedAt(int $basisPoints): static
    {
        return $this->state(fn (array $attributes): array => [
            'tax_rate' => $basisPoints,
        ]);
    }

    /**
     * An item one order holds at most $max of.
     */
    public function limitedPerOrder(int $max): static
    {
        return $this->state(fn (array $attributes): array => [
            'max_per_order' => $max,
        ]);
    }

    /**
     * An item someone counts, with $count left.
     */
    public function stocked(int $count): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_quantity' => $count,
        ]);
    }

    /**
     * An item with every language filled in.
     */
    public function translated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => [
                Locale::English->value => data_get($attributes, 'name.'.Locale::English->value),
                Locale::Tamil->value => 'பொருள் '.fake()->unique()->numberBetween(1, 9999),
            ],
            'description' => [
                Locale::English->value => data_get($attributes, 'description.'.Locale::English->value),
                Locale::Tamil->value => 'ஒரு நல்ல தேர்வு.',
            ],
        ]);
    }

    /**
     * An item with no description, which is allowed and common.
     */
    public function withoutDescription(): static
    {
        return $this->state(fn (array $attributes): array => [
            'description' => null,
        ]);
    }

    /**
     * Off the menu for now, and saying why.
     *
     * Defaults to sold out, which is the common reason; pass
     * ItemAvailability::TemporarilyUnavailable for the other one.
     */
    public function unavailable(ItemAvailability $reason = ItemAvailability::OutOfStock): static
    {
        return $this->state(fn (array $attributes): array => [
            'availability' => $reason,
        ]);
    }
}
