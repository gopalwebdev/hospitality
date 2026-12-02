<?php

namespace App\Filament\Platform\Resources\TenantTypes\Tables;

use App\Enums\LocationKind;
use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use App\Models\TenantType;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TenantTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->icon(Heroicon::OutlinedTag)
                    ->searchable()
                    ->sortable(),

                TextColumn::make('location_kinds')
                    ->label('Location kinds')
                    ->badge()
                    ->formatStateUsing(fn (LocationKind $state): string => $state->label())
                    ->icon(fn (LocationKind $state): Heroicon => $state->icon()),

                TextColumn::make('default_location_kind')
                    ->label('New locations start as')
                    ->formatStateUsing(fn (LocationKind $state): string => $state->label())
                    ->placeholder('Ask each time'),

                TextColumn::make('tenants_count')
                    ->label('Tenants')
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->counts('tenants')
                    ->sortable(),
            ])
            ->recordActions([
                // Three fields: a modal sized to them, not to the screen.
                EditAction::make()
                    ->modalWidth(Width::Large),

                // Disabled while any tenant is of this type; the tooltip on the
                // disabled button says why rather than leaving a gap.
                DeleteAction::make()
                    ->disabled(fn (TenantType $record): bool => ! TenantTypeResource::canDelete($record))
                    ->tooltip(fn (TenantType $record): string => $record->undeletableReason() ?? 'Delete'),
            ])
            // No bulk delete: whether a type may go is a per-record question.
            ->defaultSort('name');
    }
}
