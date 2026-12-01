<?php

namespace App\Filament\Schemas;

/**
 * Typed reads of the data a Filament form or action hands back.
 *
 * Filament passes submitted state to closures and hooks as a bare `array`,
 * which is what it is at runtime: keys from the schema, values from the
 * browser. Eloquent's create(), fill() and update() want attribute names, so
 * this is where that array is checked and given its type, rather than each
 * caller casting its way past the question.
 */
class FormData
{
    /**
     * The submitted fields, keyed by field name.
     *
     * A form's state is keyed by its fields' names; anything else in the
     * array is not a field and is left behind.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    public static function fields(array $data): array
    {
        return array_filter($data, is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /**
     * A whole number from a field, an action argument or a select's value.
     *
     * Browsers send numbers as strings, so a numeric string counts; a missing,
     * blank or non-numeric value is the default.
     *
     * @param  array<mixed>  $data
     */
    public static function integer(array $data, string $key, int $default = 0): int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * A whole number, or null when the field was left blank.
     *
     * @param  array<mixed>  $data
     */
    public static function integerOrNull(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * The ids a multiple select holds; anything that is not a number is dropped.
     *
     * @param  array<mixed>  $data
     * @return list<int>
     */
    public static function integers(array $data, string $key): array
    {
        $values = $data[$key] ?? null;
        $integers = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if (is_numeric($value)) {
                $integers[] = (int) $value;
            }
        }

        return $integers;
    }

    /**
     * The strings a multiple select or checkbox list holds; anything else is dropped.
     *
     * @param  array<mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $values = $data[$key] ?? null;
        $strings = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value)) {
                $strings[] = $value;
            }
        }

        return $strings;
    }

    /**
     * A text field's value, or null when it was left blank.
     *
     * @param  array<mixed>  $data
     */
    public static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && filled($value) ? $value : null;
    }
}
