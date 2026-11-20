<?php

use App\Models\Goal;
use App\Models\Task;

test('result progress is based on growth from the initial value', function () {
    $goal = new Goal([
        'initial_value' => 100,
        'target_value' => 300,
        'current_value' => 200,
    ]);

    expect($goal->resultProgress())->toBe(50.0);
});

test('result progress is clamped between zero and one hundred', function () {
    $goal = new Goal([
        'initial_value' => 100,
        'target_value' => 200,
        'current_value' => 400,
    ]);
    expect($goal->resultProgress())->toBe(100.0);

    $goal->current_value = 50;
    expect($goal->resultProgress())->toBe(0.0);
});

test('execution progress is null when a goal has no tasks', function () {
    $goal = new Goal;
    $goal->setRelation('tasks', collect());

    expect($goal->executionProgress())->toBeNull();
});

test('execution progress reflects completed related tasks', function () {
    $goal = new Goal;
    $goal->setRelation('tasks', collect([
        new Task(['status' => 'done']),
        new Task(['status' => 'todo']),
    ]));

    expect($goal->executionProgress())->toBe(50.0);
});
