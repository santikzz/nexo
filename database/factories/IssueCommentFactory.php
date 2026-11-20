<?php

namespace Database\Factories;

use App\Models\Issue;
use App\Models\IssueComment;
use Illuminate\Database\Eloquent\Factories\Factory;

class IssueCommentFactory extends Factory
{
    protected $model = IssueComment::class;

    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'user_id' => null,
            'body' => fake()->paragraph(),
        ];
    }
}
