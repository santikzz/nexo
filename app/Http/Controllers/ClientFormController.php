<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Traits\HasTableFilters;
use App\Mail\NoticeEmail;
use App\Models\ClientForm;
use App\Models\FormTemplate;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forms sent to clients and their answers, for the team. The same list serves the
 * global page and the forms tab of a project. The client's side is
 * PublicFormController.
 */
class ClientFormController extends Controller
{
    use HasTableFilters;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ClientForm::class);

        return $this->renderList($request, ClientForm::query()->visibleTo($request->user()));
    }

    public function projectIndex(Request $request, Project $project): Response
    {
        $this->authorize('viewAny', ClientForm::class);
        abort_unless($project->hasMember($request->user()), 403);

        return $this->renderList($request, ClientForm::query()->where('project_id', $project->id), $project);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ClientForm::class);

        $data = $request->validate([
            'template' => ['required', 'string', 'exists:form_templates,uuid'],
            'client_name' => ['required', 'string', 'max:255'],
            'project' => ['nullable', 'string'],
        ]);

        $template = FormTemplate::where('uuid', $data['template'])->firstOrFail();

        $form = ClientForm::create([
            'form_template_id' => $template->id,
            'project_id' => $this->projectId($request),
            'created_by' => $request->user()->id,
            'client_name' => $data['client_name'],
            'name' => $template->name,
            'title' => $template->title,
            'description' => $template->description,
            'sections' => $template->sections,
            'success_message' => $template->success_message,
        ]);

        // the page of the form opens with the share dialog
        return redirect()->route('forms.show', ['form' => $form, 'share' => 1]);
    }

    public function show(Request $request, ClientForm $form): Response
    {
        $this->authorize('view', $form);

        return Inertia::render('dashboard/forms/show', [
            'form' => [
                ...$form->summary(),
                'sections' => $form->sections,
                'answers' => $form->presentAnswers(),
            ],
            'projects' => $this->projectOptions($request->user()),
        ]);
    }

    public function update(Request $request, ClientForm $form): RedirectResponse
    {
        $this->authorize('update', $form);

        $data = $request->validate([
            'client_name' => ['required', 'string', 'max:255'],
            'project' => ['nullable', 'string'],
            'is_open' => ['required', 'boolean'],
        ]);

        $form->update([
            'client_name' => $data['client_name'],
            'project_id' => $this->projectId($request),
            'is_open' => $data['is_open'],
        ]);

        return back()->with('success', 'forms.updated');
    }

    public function destroy(ClientForm $form): RedirectResponse
    {
        $this->authorize('delete', $form);

        $form->delete();

        return redirect()->route('forms.index')->with('success', 'forms.deleted');
    }

    public function send(Request $request, ClientForm $form): RedirectResponse
    {
        $this->authorize('update', $form);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        Mail::to($data['email'])->queue(new NoticeEmail(
            'Formulario para completar', $form->title, $request->user()->name, $data['message'], $form->publicUrl(), 'Completar el formulario',
        ));

        return back()->with('success', 'forms.sent');
    }

    public function download(ClientForm $form, string $file): RedirectResponse
    {
        $this->authorize('view', $form);

        $stored = $form->findFile($file) ?? abort(404);

        return redirect()->away(mediaTemporaryUrl($stored['path'], 1, 'attachment', $stored['name']));
    }

    private function renderList(Request $request, Builder $query, ?Project $project = null): Response
    {
        $query = $this->applySearch($query->with('project'), $request, ['name', 'client_name']);
        $query = $this->applySorting($query, $request, ['client_name', 'created_at', 'submitted_at']);

        return Inertia::render('dashboard/forms/index', [
            'project' => $project ? ['uuid' => $project->uuid, 'name' => $project->name] : null,
            'forms' => $query->withStatus($request->input('status'))
                ->paginate($this->getPaginationParams($request)['per_page'])
                ->withQueryString()
                ->through(fn (ClientForm $form) => $form->summary()),
            'filters' => $this->getFilterValues($request, ['search', 'status', 'sort', 'direction', 'per_page']),
            'statuses' => ClientForm::STATUSES,
            'templates' => FormTemplate::orderBy('name')->get()->map(fn (FormTemplate $template) => $template->summary()),
            'projects' => $this->projectOptions($request->user()),
        ]);
    }

    // a form can only be put in a project the person belongs to
    private function projectId(Request $request): ?int
    {
        if (! $request->filled('project')) {
            return null;
        }

        $project = Project::where('uuid', $request->input('project'))->first();
        if (! $project?->hasMember($request->user())) {
            throw ValidationException::withMessages(['project' => __('validation.exists', ['attribute' => 'project'])]);
        }

        return $project->id;
    }

    private function projectOptions(User $user): Collection
    {
        return Project::query()
            ->unless($user->allows(Permission::AdminProjects), fn (Builder $query) => $query
                ->whereHas('users', fn (Builder $users) => $users->whereKey($user->id)))
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project) => ['uuid' => $project->uuid, 'name' => $project->name]);
    }
}
