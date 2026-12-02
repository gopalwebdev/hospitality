<?php

namespace App\Filament\Platform\Resources\TenantTypes\Schemas;

use App\Enums\LocationKind;
use App\Models\TenantType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TenantTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Tenant type')
                    ->icon(Heroicon::OutlinedTag)
                    ->compact()
                    ->columns(['default' => 1, 'lg' => 3])
                    ->schema(self::components()),
            ]);
    }

    /**
     * The fields, shared with the tenant form's "new type" option, which
     * opens them in a modal of its own.
     *
     * @return list<TextInput|ToggleButtons|Select>
     */
    public static function components(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(64)
                ->unique(TenantType::class, 'name', ignoreRecord: true)
                ->placeholder('Hotel')
                ->prefixIcon(Heroicon::OutlinedTag),

            // Which kinds of location a tenant of this type may create.
            // Three choices, so buttons rather than a list to open.
            ToggleButtons::make('location_kinds')
                ->label('Location kinds')
                ->options(LocationKind::options())
                ->icons(self::kindIcons())
                ->multiple()
                ->inline()
                ->required()
                ->live(),

            // Preselected on a new location; only a kind the type offers.
            Select::make('default_location_kind')
                ->label('New locations start as')
                ->placeholder('Ask each time')
                ->options(fn (Get $get): array => array_intersect_key(
                    LocationKind::options(),
                    array_flip(self::chosenKinds($get)),
                ))
                ->in(fn (Get $get): array => self::chosenKinds($get))
                ->native(false),
        ];
    }

    /**
     * The kinds ticked so far, as stored values.
     *
     * @return list<string>
     */
    private static function chosenKinds(Get $get): array
    {
        $kinds = $get('location_kinds');

        $values = [];

        foreach (is_array($kinds) ? $kinds : [] as $kind) {
            if ($kind instanceof LocationKind) {
                $values[] = $kind->value;
            } elseif (is_string($kind)) {
                $values[] = $kind;
            }
        }

        return $values;
    }

    /**
     * @return array<string, Heroicon>
     */
    private static function kindIcons(): array
    {
        $icons = [];

        foreach (LocationKind::cases() as $kind) {
            $icons[$kind->value] = $kind->icon();
        }

        return $icons;
    }
}
