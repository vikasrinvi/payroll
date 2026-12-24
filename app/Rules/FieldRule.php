<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use InvalidArgumentException;

/**
 * A named rule from config/field_rules.php, e.g. new FieldRule('person_name').
 * The browser checks the very same pattern (public/js/form-validation.js).
 */
class FieldRule implements Rule
{
    private string $name;

    public function __construct(string $name)
    {
        if (! config('field_rules.' . $name)) {
            throw new InvalidArgumentException("Unknown field rule: {$name}");
        }
        $this->name = $name;
    }

    /**
     * @param  string  $attribute
     * @param  mixed  $value
     */
    public function passes($attribute, $value): bool
    {
        if ($value === null || $value === '') {
            return true; // "required" decides about empty values
        }
        if (! is_scalar($value)) {
            return false;
        }

        $rule = config('field_rules.' . $this->name);
        $text = (string) $value;
        if (! empty($rule['strip'])) {
            $text = preg_replace('/' . $rule['strip'] . '/u', '', $text);
        }

        return (bool) preg_match('/' . $rule['pattern'] . '/u', $text);
    }

    public function message(): string
    {
        return __('field_rules.' . $this->name);
    }

    /** All rules with their messages, for the browser. */
    public static function forBrowser(): array
    {
        $rules = [];
        foreach (config('field_rules') as $name => $rule) {
            $rules[$name] = [
                'pattern' => $rule['pattern'],
                'strip' => $rule['strip'] ?? null,
                'message' => __('field_rules.' . $name),
            ];
        }

        return $rules;
    }
}
