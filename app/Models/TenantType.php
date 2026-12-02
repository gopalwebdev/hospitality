<?php

namespace App\Models;

use App\Enums\LocationKind;
use App\Observers\TenantTypeObserver;
use Carbon\CarbonImmutable;
use Database\Factories\TenantTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A kind of business a tenant can be — Hotel, Restaurant, Hospital — kept as
 * rows the product team manage from the panel, not as an enum.
 *
 * What a type decides is which kinds of location its tenants are offered, and
 * which one a new location starts as. Nothing else varies by it. A tenant need
 * not have one, and a type still linked to a tenant may not be deleted.
 *
 * @property int $id
 * @property string $name
 * @property Collection<int, LocationKind> $location_kinds
 * @property LocationKind|null $default_location_kind
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int|null $tenants_count
 */
#[Fillable(['name', 'location_kinds', 'default_location_kind'])]
#[ObservedBy([TenantTypeObserver::class])]
class TenantType extends Model
{
    /** @use HasFactory<TenantTypeFactory> */
    use HasFactory;

    /**
     * @return HasMany<Tenant, $this>
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /**
     * Why this type may not be deleted, or null when it may be.
     *
     * Reads a loaded tenants_count where there is one, so a table asking per
     * row costs nothing extra.
     */
    public function undeletableReason(): ?string
    {
        $count = $this->tenants_count ?? $this->tenants()->count();

        return $count > 0
            ? sprintf('%d %s this type. Change their type before deleting it.', $count, $count === 1 ? 'tenant is' : 'tenants are')
            : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_kinds' => AsEnumCollection::of(LocationKind::class),
            'default_location_kind' => LocationKind::class,
        ];
    }
}
