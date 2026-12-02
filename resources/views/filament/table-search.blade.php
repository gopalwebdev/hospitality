{{--
    Every table's search box, wider than Filament draws it.

    Filament sizes the field to its placeholder, which leaves a search for a
    name and an email almost no room; it has no setting for the width, so this
    is the one rule that sets it. On a phone the box already takes the row.
--}}
<style>
    @media (min-width: 640px) {
        .fi-ta-search-field {
            width: 24rem;
            max-width: 100%;
        }
    }
</style>
