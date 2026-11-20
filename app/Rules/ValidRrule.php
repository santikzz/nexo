<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Recurr\Rule;

// validates user-supplied recurrence rules. only the subset the UI can build is
// accepted here; rules pulled from google bypass validation and are stored as-is.
class ValidRrule implements ValidationRule
{
    private const ALLOWED_FREQS = ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail('The :attribute is not a valid recurrence rule.');

            return;
        }

        try {
            $rule = new Rule($value);
        } catch (\Exception) {
            $fail('The :attribute is not a valid recurrence rule.');

            return;
        }

        if (! in_array($rule->getFreqAsText(), self::ALLOWED_FREQS, true)) {
            $fail('The :attribute uses an unsupported frequency.');
        }

        if ($rule->getCount() !== null && $rule->getCount() > 1000) {
            $fail('The :attribute repeats too many times.');
        }
    }
}
