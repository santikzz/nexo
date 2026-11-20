<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Services\ImageOptimizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],

            // a file replaces the image, an empty value removes it, no key keeps it
            'avatar' => ['nullable', ...ImageOptimizer::rules()],
            'banner' => ['nullable', ...ImageOptimizer::rules()],

            // public profile
            'title' => ['nullable', 'string', 'max:80'],
            'pronouns' => ['nullable', 'string', 'max:40'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['nullable', 'timezone:all'],
            'banner_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'links' => ['nullable', 'array', 'max:5'],
            'links.*' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }
}
