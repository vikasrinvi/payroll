<?php

namespace App\Support;

/**
 * The (i) text of a form field (resources/lang/en/field_help.php), found from the form's fields:
 * shared/form-modal is given a form's field list (config payroll.forms.*), which tells which form it is.
 */
class FieldHelp
{
    /** Which config form these fields are (same field names and labels), or null. */
    public static function formKey(array $fields): ?string
    {
        $names = self::names($fields);
        foreach (config('payroll.forms', []) as $key => $formFields) {
            if (self::names($formFields) === $names) {
                return $key;
            }
        }

        return null;
    }

    public static function text(?string $form, array $field): ?string
    {
        $name = $field['name'] ?? '';
        $key = 'field_help.' . $form . '.' . $name;
        if ($form && $name && __($key) !== $key) {
            return __($key);
        }

        return $field['info'] ?? $field['help'] ?? null;
    }

    private static function names(array $fields): array
    {
        return array_values(array_filter(array_map(function ($field) {
            return is_array($field) && isset($field['name']) ? $field['name'] . '|' . ($field['label'] ?? '') : null;
        }, $fields)));
    }
}
