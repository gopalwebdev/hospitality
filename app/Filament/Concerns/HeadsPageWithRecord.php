<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Support\Htmlable;

/**
 * An edit or view page headed by the record itself, with a one-line summary.
 *
 * "Edit Gopal Narayanan" says what the page does, which the breadcrumbs and
 * the form already say; the record's own name says whose page it is. The
 * summary under it comes from the resource's `recordSummary()`, so the edit
 * and view pages of one resource always read the same.
 */
trait HeadsPageWithRecord
{
    public function getHeading(): string
    {
        return $this->getRecordTitle();
    }

    public function getSubheading(): string|Htmlable|null
    {
        $resource = static::getResource();

        if (! method_exists($resource, 'recordSummary')) {
            return null;
        }

        return once(fn (): string|Htmlable => $resource::recordSummary($this->getRecord()));
    }
}
