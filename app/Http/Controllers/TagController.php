<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tags are global, admin-managed labels with a hex colour. Everything lives on a
 * single index page; create/edit happen in a dialog.
 */
class TagController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Tag::class);

        $tags = Tag::query()
            ->withCount('tasks')
            ->orderBy('name')
            ->get()
            ->map(fn (Tag $tag) => $this->present($tag));

        return Inertia::render('dashboard/admin/tags', [
            'tags' => $tags,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Tag::class);

        $validated = $this->validateData($request);

        Tag::create($validated);

        return back()->with('success', 'tag.created');
    }

    public function update(Request $request, Tag $tag)
    {
        $this->authorize('update', $tag);

        $validated = $this->validateData($request, $tag);

        $tag->update($validated);

        return back()->with('success', 'tag.updated');
    }

    public function destroy(Tag $tag)
    {
        $this->authorize('delete', $tag);

        $tag->delete();

        return back()->with('success', 'tag.deleted');
    }

    // ------------------------------------------------------------------------------

    private function validateData(Request $request, ?Tag $tag = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags')->ignore($tag?->id)],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
    }

    private function present(Tag $tag): array
    {
        return [
            'id' => $tag->id,
            'uuid' => $tag->uuid,
            'name' => $tag->name,
            'color' => $tag->color,
            'tasks_count' => $tag->tasks_count,
        ];
    }
}
