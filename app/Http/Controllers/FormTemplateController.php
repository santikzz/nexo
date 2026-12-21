<?php

namespace App\Http\Controllers;

use App\Models\FormTemplate;
use App\Support\FormSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// the question sets the team sends to clients; listed on the forms index
class FormTemplateController extends Controller
{
    public function create(): Response
    {
        $this->authorize('create', FormTemplate::class);

        return Inertia::render('dashboard/forms/template', ['template' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', FormTemplate::class);

        FormTemplate::create([...$this->validateData($request), 'created_by' => $request->user()->id]);

        return $this->toList()->with('success', 'forms.template_saved');
    }

    public function edit(FormTemplate $template): Response
    {
        $this->authorize('update', $template);

        return Inertia::render('dashboard/forms/template', ['template' => $template->present()]);
    }

    public function update(Request $request, FormTemplate $template): RedirectResponse
    {
        $this->authorize('update', $template);

        $template->update($this->validateData($request));

        return $this->toList()->with('success', 'forms.template_saved');
    }

    public function duplicate(Request $request, FormTemplate $template): RedirectResponse
    {
        $this->authorize('create', FormTemplate::class);

        $copy = $template->replicate(['uuid']);
        $copy->name = mb_substr($template->name, 0, 240).' (copia)';
        $copy->created_by = $request->user()->id;
        $copy->save();

        return redirect()->route('forms.templates.edit', $copy)->with('success', 'forms.template_duplicated');
    }

    // forms already sent keep their own copy of the questions
    public function destroy(FormTemplate $template): RedirectResponse
    {
        $this->authorize('delete', $template);

        $template->delete();

        return $this->toList()->with('success', 'forms.template_deleted');
    }

    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'success_message' => ['nullable', 'string', 'max:5000'],
            ...FormSchema::rules(),
        ]);

        return [
            'name' => $data['name'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'success_message' => $data['success_message'] ?? null,
            'sections' => FormSchema::normalize($data['sections']),
        ];
    }

    private function toList(): RedirectResponse
    {
        return redirect()->route('forms.index', ['tab' => 'templates']);
    }
}
