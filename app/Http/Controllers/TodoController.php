<?php

namespace App\Http\Controllers;

use App\Models\Todo;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Personal todo list. Todos are never shared: every query is scoped to the
 * requester and ownership is enforced in TodoPolicy.
 *
 * Only the index is an Inertia page. The list updates optimistically in the
 * browser, so the write endpoints answer json (like the notification bell)
 * instead of redirecting back through a full Inertia visit.
 */
class TodoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Todo::class);

        $todos = Todo::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('is_done')
            ->latest()
            ->get()
            ->map(fn (Todo $todo) => $this->present($todo));

        return Inertia::render('dashboard/todo/index', [
            'todos' => $todos,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Todo::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $todo = Todo::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'is_done' => false,
        ]);

        return response()->json($this->present($todo), 201);
    }

    public function update(Request $request, Todo $todo)
    {
        $this->authorize('update', $todo);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'is_done' => ['sometimes', 'boolean'],
        ]);

        $todo->fill($validated)->save();

        return response()->json($this->present($todo));
    }

    public function destroyCompleted(Request $request)
    {
        $this->authorize('viewAny', Todo::class);

        Todo::query()
            ->where('user_id', $request->user()->id)
            ->where('is_done', true)
            ->delete();

        return response()->noContent();
    }

    public function destroy(Todo $todo)
    {
        $this->authorize('delete', $todo);

        $todo->delete();

        return response()->noContent();
    }

    // ------------------------------------------------------------------------------

    private function present(Todo $todo): array
    {
        return [
            'uuid' => $todo->uuid,
            'title' => $todo->title,
            'is_done' => $todo->is_done,
            'created_at' => $todo->created_at,
        ];
    }
}
