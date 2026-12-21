<?php

namespace App\Models;

use App\Support\FormSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A reusable set of questions ("first client, landing page"). Shared by everyone
 * who holds forms.use. Sending it copies it into a ClientForm, so editing a
 * template never changes what a client already received. See App\Support\FormSchema
 * for the shape of sections.
 */
class FormTemplate extends Model
{
    protected $fillable = ['created_by', 'name', 'title', 'description', 'sections', 'success_message'];

    protected function casts(): array
    {
        return ['sections' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (FormTemplate $template) {
            $template->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function present(): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'success_message' => $this->success_message,
            'sections' => $this->sections,
        ];
    }

    public function summary(): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'title' => $this->title,
            'sections_count' => count($this->sections),
            'questions_count' => count(FormSchema::questions($this->sections)),
        ];
    }
}
