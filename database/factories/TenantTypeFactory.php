<?php

namespace Database\Factories;

use App\Enums\LocationKind;
use App\Models\TenantType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantType>
 */
class TenantTypeFactory extends Factory
{
    #[\Override]
    protected $model = TenantType::class;

    /**
     * A type offering every kind of location, preselecting none.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()),
            'location_kinds' => LocationKind::cases(),
            'default_location_kind' => null,
        ];
    }

    /**
     * Rooms and areas, starting with a room — what the seeded Hotel offers.
     */
    public function hotel(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Hotel',
            'location_kinds' => [LocationKind::Room, LocationKind::Area],
            'default_location_kind' => LocationKind::Room,
        ]);
    }

    /**
     * Tables and areas, starting with a table — what the seeded Restaurant offers.
     */
    public function restaurant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Restaurant',
            'location_kinds' => [LocationKind::Table, LocationKind::Area],
            'default_location_kind' => LocationKind::Table,
        ]);
    }
}
