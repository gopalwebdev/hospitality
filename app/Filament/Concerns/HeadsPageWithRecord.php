<?php

namespace App\Filament\Concerns;

use App\Filament\Contracts\SummarisesRecords;
use Illuminate\Contracts\Support\Htmlable;

/**
 * An edit page headed by the record itself, with a one-line summary.
 *
 * "Edit Gopal Narayanan" says what the page does, which the breadcrumbs and
 * the form already say; the record's own name says whose page it is. The
 * summary under it comes from the resource's `recordSummary()`, which a
 * resource offers by implementing SummarisesRecords.
 */
trait HeadsPageWithRecord
{
    public function getHeading(): string|Htmlable
    {
        return $this->getRecordTitle();
    }

    public function getSubheading(): string|Htmlable|null
    {
        $resource = static::getResource();

        if (! is_subclass_of($resource, SummarisesRecords::class)) {
            return null;
        }

        return once(fn (): string|Htmlable => $resource::recordSummary($this->getRecord()));
    }
}
