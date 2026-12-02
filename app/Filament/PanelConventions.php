<?php

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Pages\BasePage;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The look every page of a panel shares, set once rather than per page.
 *
 * Applied from a panel's `bootUsing()`, so it holds only for the panel that
 * calls it — the product team panel today; the tenant panel opts in later.
 * Filament keeps these settings statically, and one request boots one panel,
 * so nothing leaks between them outside a test process.
 *
 * What it settles:
 * - **Save and Cancel** ride at the foot of the screen and sit at its right
 *   edge on every create, edit and settings page, each with its icon.
 * - **View, Edit and Delete** are icon buttons named by a tooltip, wherever
 *   they appear — a table row or a page header — so a page's own actions read
 *   the same as its table's.
 * - **A form modal's buttons** sit at its right edge like a page's do. A
 *   confirmation keeps Filament's centred layout.
 */
final class PanelConventions
{
    private static bool $isApplied = false;

    public static function apply(): void
    {
        BasePage::stickyFormActions();
        BasePage::alignFormActionsEnd();

        // configureUsing() adds a listener each time it is called, and a
        // test process boots a panel once per test.
        if (self::$isApplied) {
            return;
        }

        self::$isApplied = true;

        Action::configureUsing(static function (Action $action): void {
            $action->modalFooterActionsAlignment(
                static fn (Action $action): ?Alignment => $action->isConfirmationRequired() ? null : Alignment::End,
            );

            // The form's own buttons, by the names Filament gives them. A page
            // that sets its own icon still wins: this runs first.
            $icon = match ($action->getName()) {
                'create' => Heroicon::OutlinedPlus,
                'save' => Heroicon::OutlinedCheck,
                'cancel' => Heroicon::OutlinedXMark,
                default => null,
            };

            if ($icon !== null) {
                $action->icon($icon);
            }
        });

        ViewAction::configureUsing(static fn (ViewAction $action): ViewAction => self::asIconButton($action, Heroicon::OutlinedEye)->color('gray'));
        EditAction::configureUsing(static fn (EditAction $action): EditAction => self::asIconButton($action, Heroicon::OutlinedPencilSquare));
        DeleteAction::configureUsing(static fn (DeleteAction $action): DeleteAction => self::asIconButton($action, Heroicon::OutlinedTrash));
    }

    /**
     * @template T of Action
     *
     * @param  T  $action
     * @return T
     */
    private static function asIconButton(Action $action, Heroicon $icon): Action
    {
        return $action
            ->iconButton()
            ->icon($icon)
            ->tooltip(static function (Action $action): ?string {
                $label = $action->getLabel();

                return $label instanceof Htmlable ? strip_tags($label->toHtml()) : $label;
            });
    }
}
