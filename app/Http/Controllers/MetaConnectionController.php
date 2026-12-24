<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Services\Meta\MetaApiException;
use App\Services\Meta\MetaClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Agency-wide Meta binding (Facebook Login for Business). Stores the long-lived
 * user token and every page / instagram account it reaches, so each project can
 * pick its own accounts from the marketing tab. Only admin.settings holders
 * connect or disconnect.
 */
class MetaConnectionController extends Controller
{
    private const SESSION_KEY = 'meta_oauth';

    public function __construct(private MetaClient $meta) {}

    public function connect(Request $request): RedirectResponse
    {
        if (! MetaClient::configured()) {
            return back()->with('error', 'marketing.meta_not_configured');
        }

        $state = Str::random(40);
        $project = Project::where('uuid', $request->query('project'))->first();

        $request->session()->put(self::SESSION_KEY, ['state' => $state, 'project' => $project?->uuid]);

        return redirect()->away($this->meta->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($request->user()->allows(Permission::AdminSettings), 403);

        $pending = $request->session()->pull(self::SESSION_KEY);
        $redirect = $this->returnTo($pending['project'] ?? null);

        $state = $request->query('state');
        if (! is_array($pending) || ! is_string($state) || ! hash_equals((string) $pending['state'], $state)) {
            return $redirect->with('error', 'marketing.meta_connect_failed');
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            // the user cancelled the dialog or meta sent an error
            return $redirect->with('error', 'marketing.meta_connect_failed');
        }

        try {
            $grant = $this->meta->exchangeCode($code);
            $me = $this->meta->me($grant['token']);
            $pages = $this->meta->pages($grant['token']);
        } catch (MetaApiException $e) {
            Log::error('Meta connect error: '.$e->getMessage());

            return $redirect->with('error', 'marketing.meta_connect_failed');
        }

        DB::transaction(function () use ($request, $grant, $me, $pages) {
            $connection = MetaConnection::updateOrCreate(
                ['meta_user_id' => $me['id']],
                [
                    'user_id' => $request->user()->id,
                    'name' => $me['name'],
                    'access_token' => $grant['token'],
                    'token_expires_at' => $grant['expires_at'],
                    'status' => MetaConnection::STATUS_ACTIVE,
                    'connected_at' => now(),
                ],
            );

            foreach ($pages as $page) {
                $this->storeAccounts($connection, $page);
            }
        });

        return $redirect->with('success', 'marketing.meta_connected');
    }

    public function disconnect(MetaConnection $connection): RedirectResponse
    {
        // accounts keep their project and history; they only lose the token until reconnected
        DB::transaction(function () use ($connection) {
            $connection->socialAccounts()->update(['access_token' => null, 'meta_connection_id' => null]);
            $connection->delete();
        });

        return back()->with('success', 'marketing.meta_disconnected');
    }

    private function storeAccounts(MetaConnection $connection, array $page): void
    {
        SocialAccount::updateOrCreate(
            ['provider' => SocialAccount::PROVIDER_FACEBOOK, 'external_id' => (string) $page['id']],
            [
                'meta_connection_id' => $connection->id,
                'page_id' => (string) $page['id'],
                'name' => $page['name'] ?? null,
                'username' => null,
                'picture_url' => $page['picture']['data']['url'] ?? null,
                'access_token' => $page['access_token'],
            ],
        );

        $instagram = $page['instagram_business_account'] ?? null;
        if (! is_array($instagram) || empty($instagram['id'])) {
            return;
        }

        SocialAccount::updateOrCreate(
            ['provider' => SocialAccount::PROVIDER_INSTAGRAM, 'external_id' => (string) $instagram['id']],
            [
                'meta_connection_id' => $connection->id,
                'page_id' => (string) $page['id'],
                'name' => $instagram['name'] ?? $instagram['username'] ?? null,
                'username' => $instagram['username'] ?? null,
                'picture_url' => $instagram['profile_picture_url'] ?? null,
                'access_token' => $page['access_token'],
            ],
        );
    }

    private function returnTo(?string $projectUuid): RedirectResponse
    {
        $project = $projectUuid ? Project::where('uuid', $projectUuid)->first() : null;

        return $project
            ? redirect()->route('projects.marketing.index', $project)
            : redirect()->route('dashboard');
    }
}
