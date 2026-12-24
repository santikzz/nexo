<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Jobs\Marketing\SyncSocialAccount;
use App\Models\BrandProfile;
use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPublication;
use App\Models\User;
use App\Services\LinkedIn\LinkedInClient;
use App\Services\Meta\MetaClient;
use App\Services\Meta\ProjectMetricsSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MarketingController extends Controller
{
    // most recent posts sent to the tab; enough for a year of a busy account
    private const POSTS_LIMIT = 300;

    private const PUBLICATIONS_LIMIT = 100;

    public function index(Request $request, Project $project)
    {
        $user = $request->user();
        $canView = $project->allows($user, ProjectPermission::MarketingView);
        $canApprove = $project->allows($user, ProjectPermission::MarketingApprove);

        // a client may hold only marketing.approve: they see the publications, not the analytics
        abort_unless($canView || $canApprove, 403);

        $canManage = $project->allows($user, ProjectPermission::MarketingManage);

        return Inertia::render('dashboard/projects/marketing/index', [
            'project' => [
                'uuid' => $project->uuid,
                'name' => $project->name,
            ],
            'canView' => $canView,
            'canManage' => $canManage,
            'canApprove' => $canApprove,
            // who "notify the client" writes to
            'clients' => $canManage
                ? $project->marketingClients()->map(fn (User $client) => ['id' => $client->id, 'name' => $client->name])
                : [],
            'publications' => $project->socialPublications()
                ->with(['targets.account', 'creator:id,name', 'reviewer:id,name'])
                ->orderByRaw('coalesce(scheduled_at, created_at) desc')
                ->limit(self::PUBLICATIONS_LIMIT)
                ->get()
                ->map(fn (SocialPublication $publication) => $publication->present()),
            ...($canView ? $this->analytics($user, $project, $canManage) : $this->noAnalytics()),
        ]);
    }

    private function analytics(User $user, Project $project, bool $canManage): array
    {
        $profile = $project->brandProfile;
        $canConnect = $user->allows(Permission::AdminSettings);

        return [
            'profile' => collect(BrandProfile::FIELDS)
                ->mapWithKeys(fn (string $field) => [$field => $profile?->{$field}]),
            'summary' => ProjectMetricsSummary::for($project),
            'posts' => SocialPost::whereIn('social_account_id', $project->socialAccounts()->select('id'))
                ->with('account:id,name,username')
                ->latest('published_at')
                ->limit(self::POSTS_LIMIT)
                ->get()
                ->map(fn (SocialPost $post) => $post->present()),
            'accounts' => $project->socialAccounts()->with('latestSnapshot')->orderBy('provider')->orderBy('name')->get()
                ->map(fn (SocialAccount $account) => $account->present()),
            // unassigned accounts this project can claim
            'availableAccounts' => $canManage
                ? SocialAccount::whereNull('project_id')->whereNotNull('meta_connection_id')
                    ->orderBy('provider')->orderBy('name')->get()
                    ->map(fn (SocialAccount $account) => $account->present())
                : [],
            'linkedin' => ['configured' => LinkedInClient::configured()],
            'meta' => [
                'configured' => MetaClient::configured(),
                'canConnect' => $canConnect,
                'connections' => $canConnect
                    ? MetaConnection::withCount('socialAccounts')->orderBy('name')->get()
                        ->map(fn (MetaConnection $connection) => [
                            'id' => $connection->id,
                            'name' => $connection->name,
                            'status' => $connection->status,
                            'token_expires_at' => $connection->token_expires_at?->toIso8601String(),
                            'accounts_count' => $connection->social_accounts_count,
                        ])
                    : [],
            ],
        ];
    }

    private function noAnalytics(): array
    {
        return [
            'profile' => null,
            'summary' => null,
            'posts' => [],
            'accounts' => [],
            'availableAccounts' => [],
            'linkedin' => ['configured' => false],
            'meta' => ['configured' => false, 'canConnect' => false, 'connections' => []],
        ];
    }

    public function updateProfile(Request $request, Project $project)
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        // the form sends the whole profile: a field left out is cleared, not kept
        $empty = array_fill_keys(BrandProfile::FIELDS, null);
        $project->brandProfile()->updateOrCreate([], [...$empty, ...$this->validateProfile($request)]);

        return back()->with('success', 'marketing.profile_saved');
    }

    public function attachAccount(Request $request, Project $project)
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        $data = $request->validate([
            'social_account_id' => ['required', 'integer', 'exists:social_accounts,id'],
        ]);

        $account = SocialAccount::findOrFail($data['social_account_id']);

        // an account belongs to one project; moving it means detaching it first
        if ($account->project_id !== null && $account->project_id !== $project->id) {
            return back()->with('error', 'marketing.account_taken');
        }

        $account->update(['project_id' => $project->id]);
        $account->startHistory();

        return back()->with('success', 'marketing.account_attached');
    }

    public function detachAccount(Project $project, SocialAccount $account)
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);
        abort_unless($account->project_id === $project->id, 404);

        // a linkedin profile was granted for this project only: its token goes with it
        $account->update($account->isMeta() ? ['project_id' => null] : ['project_id' => null, 'access_token' => null, 'token_expires_at' => null]);

        return back()->with('success', 'marketing.account_detached');
    }

    public function sync(Project $project)
    {
        $this->authorizeProject($project, ProjectPermission::MarketingManage);

        $ids = $project->socialAccounts()->whereNotNull('access_token')
            ->where('provider', '!=', SocialAccount::PROVIDER_LINKEDIN)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return back()->with('error', 'marketing.sync_nothing');
        }

        $ids->each(fn (int $id) => SyncSocialAccount::dispatch($id));

        return back()->with('success', 'marketing.sync_started');
    }

    private function authorizeProject(Project $project, ProjectPermission $permission): void
    {
        abort_unless($project->allows(request()->user(), $permission), 403);
    }

    private function validateProfile(Request $request): array
    {
        return $request->validate([
            'industry' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'max:2000'],
            'tone' => ['nullable', 'string', 'max:255'],
            'differentiator' => ['nullable', 'string', 'max:2000'],
            'primary_conversion' => ['nullable', 'string', 'max:255'],
            'competitors' => ['nullable', 'string', 'max:2000'],
            'posting_frequency' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
