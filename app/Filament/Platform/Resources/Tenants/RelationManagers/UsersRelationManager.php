<?php

namespace App\Filament\Platform\Resources\Tenants\RelationManagers;

use App\Enums\Role as RoleEnum;
use App\Filament\Platform\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Who staffs this tenant, shown under its own record.
 *
 * Read-only on purpose. An account is platform-wide, so creating, moving and
 * deleting one all belong to the Users resource, which is the only place that
 * knows about the product team as well; this is the roster answering "who is
 * at this tenant", with a way through to each account. Roster membership
 * itself is a tenant's own business and is changed from its panel.
 */
class UsersRelationManager extends RelationManager
{
    #[\Override]
    protected static string $relationship = 'users';

    #[\Override]
    protected static ?string $title = 'Users';

    #[\Override]
    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedUsers;

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->heading('Users')
            ->description('Every account on this tenant’s roster.')
            ->columns([
                // The email sits under the name rather than in a column of its
                // own, so a row is two short lines instead of a wide one.
                TextColumn::make('name')
                    ->icon(Heroicon::OutlinedUser)
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),

                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Str::headline($state))
                    ->color(fn (string $state): string => RoleEnum::tryFrom($state)?->color() ?? 'gray')
                    ->placeholder('No role'),

                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Blocked')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedNoSymbol)
                    ->sortable(),

                // The address is verified by the first code that is used, so
                // this is when they first signed in — or that they never have.
                TextColumn::make('email_verified_at')
                    ->label('First signed in')
                    ->date()
                    ->placeholder('Never')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Added')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('Role')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),

                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->trueLabel('Active')
                    ->falseLabel('Blocked'),
            ])
            ->headerActions([
                // Accounts are created in the Users resource, which holds the
                // one-time code confirmation that authorises it. This carries
                // the tenant through so the form opens already filled in.
                CreateAction::make()
                    ->label('Add an account')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->url(fn (): string => UserResource::getUrl('create', [
                        'tenant_id' => $this->getOwnerRecord()->getKey(),
                    ])),
            ])
            // The whole row opens the account, so a fingertip has more to hit
            // than the pencil.
            ->recordUrl(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->tooltip('Edit account')
                    ->url(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record])),
            ])
            ->emptyStateHeading('Nobody works here yet')
            ->emptyStateDescription('A tenant needs an owner before anyone can sign in to run it.')
            ->emptyStateIcon(Heroicon::OutlinedUsers)
            ->defaultSort('name');
    }
}
