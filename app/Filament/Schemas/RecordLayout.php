<?php

namespace App\Filament\Schemas;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;

/**
 * A record page as a main column and a narrower aside, the way the product
 * team's forms and views are laid out.
 *
 * Both panels run at full width so tables have room, which left a form of
 * one-column sections stretching every field across the screen. The main
 * column holds what a record *is* (identity, address, permissions); the aside
 * holds how it is set up (status, type, limits, where it belongs). Below
 * `lg` the aside stacks under the main column, in that order.
 */
final class RecordLayout
{
    /**
     * @param  list<Component>  $main
     * @param  list<Component>  $aside
     */
    public static function make(array $main, array $aside): Grid
    {
        return Grid::make(['default' => 1, 'lg' => 3])
            ->schema([
                Group::make($main)
                    ->columnSpan(['lg' => 2]),

                Group::make($aside)
                    ->columnSpan(['lg' => 1]),
            ]);
    }
}
