<?php

use App\Support\FormSchema;

function schemaWith(array $question): array
{
    return [['title' => null, 'description' => null, 'questions' => [['id' => 'q', 'label' => 'Q', 'help' => null, 'required' => true, ...$question]]]];
}

function cleaned(array $question, mixed $value): mixed
{
    return FormSchema::clean(schemaWith($question), ['q' => $value], [])['q'] ?? null;
}

test('text, dates and scales drop what does not fit', function () {
    expect(cleaned(['type' => 'short'], str_repeat('a', 600)))->toHaveLength(500)
        ->and(cleaned(['type' => 'short'], ['x']))->toBeNull()
        ->and(cleaned(['type' => 'long'], '   '))->toBeNull()
        ->and(cleaned(['type' => 'date'], '2026-12-21'))->toBe('2026-12-21')
        ->and(cleaned(['type' => 'date'], '2026-02-31'))->toBeNull()
        ->and(cleaned(['type' => 'scale'], '3'))->toBe(3)
        ->and(cleaned(['type' => 'scale'], 6))->toBeNull();
});

test('a single choice keeps one answer', function () {
    $question = ['type' => 'single', 'options' => ['A', 'B'], 'allow_other' => true];

    expect(cleaned($question, ['choices' => ['A', 'B'], 'other' => 'x']))->toBe(['choices' => ['A'], 'other' => null])
        ->and(cleaned($question, ['choices' => [], 'other' => 'x']))->toBe(['choices' => [], 'other' => 'x'])
        ->and(cleaned([...$question, 'allow_other' => false], ['choices' => [], 'other' => 'x']))->toBeNull()
        ->and(cleaned($question, 'A'))->toBeNull();
});

test('a required grid is missing until every row has a mark', function () {
    $sections = schemaWith(['type' => 'grid', 'rows' => [['left' => 'a', 'right' => 'b'], ['left' => 'c', 'right' => 'd']]]);

    expect(FormSchema::missing($sections, ['q' => [0 => 1]]))->toBe(['q'])
        ->and(FormSchema::countAnswered($sections, ['q' => [0 => 1]]))->toBe(0)
        ->and(FormSchema::missing($sections, ['q' => [0 => 1, 1 => 5]]))->toBe([]);
});
