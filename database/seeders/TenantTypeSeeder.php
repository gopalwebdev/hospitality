<?php

namespace Database\Seeders;

use App\Enums\LocationKind;
use App\Models\TenantType;
use Illuminate\Database\Seeder;

/**
 * The starting tenant types. They are rows the product team edit from the
 * panel afterwards, so re-running only adds a type that is missing by name and
 * never reverts what was changed.
 */
class TenantTypeSeeder extends Seeder
{
    /**
     * @var list<array{name: string, location_kinds: list<LocationKind>, default_location_kind: LocationKind}>
     */
    private const array TYPES = [
        ['name' => 'Hotel', 'location_kinds' => [LocationKind::Room, LocationKind::Area], 'default_location_kind' => LocationKind::Room],
        ['name' => 'Restaurant', 'location_kinds' => [LocationKind::Table, LocationKind::Area], 'default_location_kind' => LocationKind::Table],
        ['name' => 'Hospital', 'location_kinds' => [LocationKind::Room, LocationKind::Area], 'default_location_kind' => LocationKind::Room],
    ];

    public function run(): void
    {
        foreach (self::TYPES as $type) {
            TenantType::query()->firstOrCreate(
                ['name' => $type['name']],
                ['location_kinds' => $type['location_kinds'], 'default_location_kind' => $type['default_location_kind']],
            );
        }
    }
}
