<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'created_by' => User::factory(),
            'type' => DocumentType::Rich->value,
            'title' => fake()->sentence(3),
            'content' => [],
            'member_read' => true,
            'member_write' => true,
            'guest_read' => false,
            'guest_write' => false,
        ];
    }

    // a personal document with no project: private to its creator.
    public function personal(): static
    {
        return $this->state(fn (array $attributes) => [
            'project_id' => null,
        ]);
    }

    // an uploaded file document instead of a written one.
    public function file(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DocumentType::File->value,
            'content' => null,
            'file_path' => 'projects/1/documents/1/'.fake()->uuid().'.pdf',
            'file_name' => 'report.pdf',
            'mime_type' => 'application/pdf',
            'size' => 12345,
        ]);
    }
}
