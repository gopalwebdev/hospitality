<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;

/**
 * The signed-in person's own account, from the user menu of either panel.
 *
 * Only the name is theirs to change. The email is how the account signs in,
 * so only the product team changes it, from the account's own page (project
 * owner, 2026-12-02); it is shown here, locked. There is no password to set,
 * so Filament's password fields are left out.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel(false)
            ->components([
                Section::make('Your account')
                    ->icon(Heroicon::OutlinedUser)
                    ->compact()
                    ->columns(['default' => 1, 'lg' => 2])
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->prefixIcon(Heroicon::OutlinedUser),

                        TextInput::make('email')
                            ->label('Email address')
                            ->prefixIcon(Heroicon::OutlinedEnvelope)
                            ->disabled()
                            ->dehydrated(false)
                            ->hintIcon(Heroicon::OutlinedLockClosed, tooltip: 'Only the product team can change your email.'),
                    ]),
            ]);
    }

    /**
     * Sticky and end-aligned where the panel says so (PanelConventions), rather
     * than the profile page's own fixed start alignment.
     */
    public function getFormActionsAlignment(): string|Alignment
    {
        return static::$formActionsAlignment;
    }
}
