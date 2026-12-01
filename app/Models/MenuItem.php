<?php

namespace App\Models;

use App\Enums\Diet;
use App\Enums\ItemAvailability;
use App\Enums\MenuItemKind;
use App\Models\Concerns\HasPricing;
use App\Models\Concerns\HasTranslatedNames;
use App\Observers\MenuItemObserver;
use Carbon\CarbonImmutable;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One item on a menu — Consumable, Goods or Service (App\Enums\MenuItemKind) — filed under exactly one category at either level.
 * Prices are integer minor units; only Consumable carries a diet mark, and Consumable and Goods take an HSN code where Service takes a SAC.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $menu_category_id
 * @property-read MenuCategory $menuCategory
 * @property string $name
 * @property string|null $description
 * @property int $price
 * @property int|null $original_price
 * @property int|null $tax_rate
 * @property string|null $hsn_sac_code
 * @property MenuItemKind $kind
 * @property Collection<int, Diet>|null $diets
 * @property ItemAvailability $availability
 * @property int|null $max_per_order
 * @property int|null $stock_quantity
 * @property bool $is_featured
 * @property int $featured_position
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'menu_category_id',
    'name',
    'description',
    'price',
    'original_price',
    'tax_rate',
    'hsn_sac_code',
    'kind',
    'diets',
    'availability',
    'max_per_order',
    'stock_quantity',
    'is_featured',
    'featured_position',
    'position',
])]
#[ObservedBy([MenuItemObserver::class])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory;

    use HasPricing;
    use HasTranslatedNames;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    /**
     * kind and stock_quantity are mirrored here because MenuItemObserver reads them before and after the row is inserted.
     *
     * @var array<string, mixed>
     */
    #[\Override]
    protected $attributes = [
        'position' => 0,
        'kind' => MenuItemKind::Consumable->value,
        'availability' => ItemAvailability::Available->value,
        'stock_quantity' => null,
        'is_featured' => false,
        'featured_position' => 0,
    ];

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<MenuCategory, $this>
     */
    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class);
    }

    /**
     * The add-on groups a guest customises this item with, one link per group in this item's own order.
     *
     * @return HasMany<MenuItemAddOnGroup, $this>
     */
    public function addOnGroupLinks(): HasMany
    {
        return $this->hasMany(MenuItemAddOnGroup::class);
    }

    /**
     * @return HasMany<MenuComboItem, $this>
     */
    public function comboItems(): HasMany
    {
        return $this->hasMany(MenuComboItem::class);
    }

    /**
     * @return BelongsToMany<MenuCombo, $this>
     */
    public function combos(): BelongsToMany
    {
        return $this->belongsToMany(MenuCombo::class, 'menu_combo_items')
            ->withPivot(['quantity', 'position'])
            ->withTimestamps();
    }

    /**
     * Every change to its count, and why.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isOrderable(): bool
    {
        return $this->availability->isOrderable();
    }

    /**
     * Whether anyone counts how many are left; one nobody counts never runs out.
     */
    public function tracksStock(): bool
    {
        return $this->stock_quantity !== null;
    }

    /**
     * Whether it costs a guest nothing — an extra pillow, a glass of water.
     */
    public function isComplimentary(): bool
    {
        return $this->price === 0;
    }

    /**
     * The one diet mark a guest reads beside this item, or null for a kind that carries none.
     *
     * An item may carry several — vegetarian and vegan together — but the menu
     * shows the strictest of them, which already says everything the others do.
     */
    public function dietMark(): ?Diet
    {
        return Diet::strictest($this->diets ?? []);
    }

    /**
     * What a guest may order right now: available, under showing categories, on a showing menu.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOrderable(Builder $query): void
    {
        $query->whereIn('availability', ItemAvailability::orderableValues())
            ->whereRelation('menuCategory', 'is_active', true)
            ->whereRelation('menuCategory.menu', 'is_active', true)
            ->where(fn (Builder $underAShowingSection): Builder => $underAShowingSection
                ->whereRelation('menuCategory', 'parent_id')
                ->orWhereRelation('menuCategory.parent', 'is_active', true));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeInMenuOrder(Builder $query): void
    {
        $query->orderBy('position')->orderBy(self::fallbackLocalePath());
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeOnMenu(Builder $query, int $menuId): void
    {
        $query->whereRelation('menuCategory', 'menu_id', $menuId);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeFeaturedOnMenu(Builder $query, int $menuId): void
    {
        $query->where('is_featured', true)->onMenu($menuId);
    }

    /**
     * The order of the featured rail, separate from an item's place in its category.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInFeaturedOrder(Builder $query): void
    {
        $query->orderBy('featured_position')->orderBy(self::fallbackLocalePath());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'original_price' => 'integer',
            'tax_rate' => 'integer',
            'kind' => MenuItemKind::class,
            'diets' => AsEnumCollection::of(Diet::class),
            'availability' => ItemAvailability::class,
            'max_per_order' => 'integer',
            'stock_quantity' => 'integer',
            'is_featured' => 'boolean',
            'featured_position' => 'integer',
            'position' => 'integer',
        ];
    }
}
