<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * The questions of a form and the answers they take. sections is a list of
 * {title, description, questions[]}; a question is {id, type, label, help,
 * required} plus what its type needs (options, rows, scale labels).
 *
 * answers is a map of question id to value:
 *   short, long, email, link  string
 *   date                      "Y-m-d"
 *   scale                     1 to 5
 *   single, multiple          {choices: string[], other: string|null}
 *   grid                      {row index: 1 to 5}
 *   files                     [{id, name, size, path}], only written by the upload
 */
class FormSchema
{
    public const TYPES = ['short', 'long', 'email', 'link', 'date', 'single', 'multiple', 'scale', 'grid', 'files'];

    public const SCALE_MAX = 5;

    private const TEXT_MAX = ['short' => 500, 'long' => 10000, 'email' => 255, 'link' => 2000];

    private const OTHER_MAX = 500;

    public static function rules(): array
    {
        $question = 'sections.*.questions.*';

        return [
            'sections' => ['required', 'array', 'min:1', 'max:30'],
            'sections.*.title' => ['nullable', 'string', 'max:150'],
            'sections.*.description' => ['nullable', 'string', 'max:1000'],
            'sections.*.questions' => ['required', 'array', 'min:1', 'max:60'],
            "{$question}.id" => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,40}$/', 'distinct'],
            "{$question}.type" => ['required', Rule::in(self::TYPES)],
            "{$question}.label" => ['required', 'string', 'max:500'],
            "{$question}.help" => ['nullable', 'string', 'max:1000'],
            "{$question}.required" => ['required', 'boolean'],
            "{$question}.options" => ["required_if:{$question}.type,single,multiple", 'nullable', 'array', 'max:60'],
            "{$question}.options.*" => ['required', 'string', 'max:300'],
            "{$question}.allow_other" => ['nullable', 'boolean'],
            "{$question}.max" => ['nullable', 'integer', 'min:1', 'max:60'],
            "{$question}.rows" => ["required_if:{$question}.type,grid", 'nullable', 'array', 'max:40'],
            "{$question}.rows.*.left" => ['required', 'string', 'max:100'],
            "{$question}.rows.*.right" => ['required', 'string', 'max:100'],
            "{$question}.min_label" => ['nullable', 'string', 'max:200'],
            "{$question}.max_label" => ['nullable', 'string', 'max:200'],
        ];
    }

    // keeps only what each question type uses, so stored forms have one shape
    public static function normalize(array $sections): array
    {
        return array_values(array_map(fn (array $section) => [
            'title' => $section['title'] ?? null,
            'description' => $section['description'] ?? null,
            'questions' => array_values(array_map(self::normalizeQuestion(...), $section['questions'])),
        ], $sections));
    }

    private static function normalizeQuestion(array $question): array
    {
        $choices = fn () => [
            'options' => array_values(array_unique($question['options'])),
            'allow_other' => (bool) ($question['allow_other'] ?? false),
        ];

        $extra = match ($question['type']) {
            'single' => $choices(),
            'multiple' => [...$choices(), 'max' => isset($question['max']) ? (int) $question['max'] : null],
            'grid' => ['rows' => array_values(array_map(fn (array $row) => ['left' => $row['left'], 'right' => $row['right']], $question['rows']))],
            'scale' => ['min_label' => $question['min_label'] ?? null, 'max_label' => $question['max_label'] ?? null],
            default => [],
        };

        return [
            'id' => $question['id'],
            'type' => $question['type'],
            'label' => $question['label'],
            'help' => $question['help'] ?? null,
            'required' => (bool) $question['required'],
            ...$extra,
        ];
    }

    /** @return array<string, array> question id => question */
    public static function questions(array $sections): array
    {
        return array_column(array_merge(...array_column($sections, 'questions')), null, 'id');
    }

    /**
     * What a client sent, reduced to valid answers. A draft is saved while it is
     * being written, so a wrong value is dropped instead of refusing the rest.
     * Files never come from here: the stored ones are kept.
     */
    public static function clean(array $sections, array $input, array $stored): array
    {
        $answers = [];

        foreach (self::questions($sections) as $id => $question) {
            $value = $question['type'] === 'files' ? ($stored[$id] ?? null) : self::cleanValue($question, $input[$id] ?? null);

            if ($value !== null && $value !== []) {
                $answers[$id] = $value;
            }
        }

        return $answers;
    }

    private static function cleanValue(array $question, mixed $value): mixed
    {
        return match ($question['type']) {
            'short', 'long', 'email', 'link' => is_string($value) && trim($value) !== ''
                ? mb_substr($value, 0, self::TEXT_MAX[$question['type']])
                : null,
            'date' => self::cleanDate($value),
            'scale' => self::cleanScale($value),
            'single', 'multiple' => self::cleanChoice($question, $value),
            'grid' => self::cleanGrid($question, $value),
            default => null,
        };
    }

    private static function cleanDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private static function cleanScale(mixed $value): ?int
    {
        return is_numeric($value) && $value >= 1 && $value <= self::SCALE_MAX ? (int) $value : null;
    }

    private static function cleanGrid(array $question, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $marks = [];
        foreach (array_keys($question['rows']) as $row) {
            $mark = self::cleanScale($value[$row] ?? null);
            if ($mark !== null) {
                $marks[$row] = $mark;
            }
        }

        return $marks;
    }

    private static function cleanChoice(array $question, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $picked = is_array($value['choices'] ?? null) ? array_filter($value['choices'], 'is_string') : [];
        $choices = array_values(array_intersect($question['options'], $picked));
        $other = $question['allow_other'] && is_string($value['other'] ?? null) && trim($value['other']) !== ''
            ? mb_substr($value['other'], 0, self::OTHER_MAX)
            : null;

        $max = $question['type'] === 'single' ? 1 : $question['max'];
        if ($max !== null) {
            $choices = array_slice($choices, 0, $max);
            $other = count($choices) >= $max ? null : $other;
        }

        return $choices === [] && $other === null ? null : ['choices' => $choices, 'other' => $other];
    }

    /** @return list<string> ids of the required questions without a full answer */
    public static function missing(array $sections, array $answers): array
    {
        return self::idsWhere($sections, fn (array $question) => $question['required']
            && ! self::isAnswered($question, $answers[$question['id']] ?? null));
    }

    /** @return list<string> ids of the email questions whose answer is not an email */
    public static function invalidEmails(array $sections, array $answers): array
    {
        return self::idsWhere($sections, fn (array $question) => $question['type'] === 'email'
            && isset($answers[$question['id']])
            && filter_var(trim($answers[$question['id']]), FILTER_VALIDATE_EMAIL) === false);
    }

    public static function countAnswered(array $sections, array $answers): int
    {
        return count(self::idsWhere($sections, fn (array $question) => self::isAnswered($question, $answers[$question['id']] ?? null)));
    }

    // array_filter keeps the ids as keys; numeric looking ids come back as int
    private static function idsWhere(array $sections, callable $matches): array
    {
        return array_map('strval', array_keys(array_filter(self::questions($sections), $matches)));
    }

    // clean() only stores real answers, so a grid is the only one that can be half done
    private static function isAnswered(array $question, mixed $answer): bool
    {
        return $question['type'] === 'grid'
            ? is_array($answer) && count($answer) === count($question['rows'])
            : filled($answer);
    }
}
