<?php

namespace App\Filament\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource whose edit page carries a one-line summary under the record's
 * name (HeadsPageWithRecord).
 */
interface SummarisesRecords
{
    public static function recordSummary(Model $record): string|Htmlable;
}
