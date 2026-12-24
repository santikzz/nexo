<?php

namespace App\Http\Controllers;

use App\Enums\ProjectPermission;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Services\LinkedIn\LinkedInApiException;
use App\Services\LinkedIn\LinkedInClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Connects a LinkedIn member profile to one project. Whoever is signed in to
 * LinkedIn in the browser grants the access, so a client's profile is connected
 * from the client's own session. Reconnecting the same profile renews its token.
 */
class LinkedInConnectionController extends Controller
{
    private const SESSION_KEY = 'linkedin_oauth';

    public function __construct(private LinkedInClient $linkedin) {}

    public function connect(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->allows($request->user(), ProjectPermission::MarketingManage), 403);

        if (! LinkedInClient::configured()) {
            return back()->with('error', 'marketing.linkedin_not_configured');
        }

        $state = Str::random(40);
        $request->session()->put(self::SESSION_KEY, ['state' => $state, 'project' => $project->uuid]);

        return redirect()->away($this->linkedin->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        $project = is_array($pending) ? Project::where('uuid', $pending['project'] ?? null)->first() : null;

        if (! $project) {
            return redirect()->route('dashboard')->with('error', 'marketing.linkedin_connect_failed');
        }

        abort_unless($project->allows($request->user(), ProjectPermission::MarketingManage), 403);

        $redirect = redirect()->route('projects.marketing.index', ['project' => $project, 'tab' => 'accounts']);
        $state = $request->query('state');
        $code = $request->query('code');

        // linkedin sends the member back with error / error_description when it refuses the grant
        if ($request->filled('error')) {
            Log::warning('LinkedIn connect refused: '.$request->query('error').' '.$request->query('error_description'));
        }

        // a bad state, or the member cancelled the dialog
        if (! is_string($state) || ! hash_equals((string) $pending['state'], $state) || ! is_string($code) || $code === '') {
            return $redirect->with('error', 'marketing.linkedin_connect_failed');
        }

        try {
            $grant = $this->linkedin->exchangeCode($code);
            $member = $this->linkedin->member($grant['token']);
        } catch (LinkedInApiException $e) {
            Log::error('LinkedIn connect error: '.$e->getMessage());

            return $redirect->with('error', 'marketing.linkedin_connect_failed');
        }

        $urn = "urn:li:person:{$member['id']}";
        $existing = SocialAccount::where('provider', SocialAccount::PROVIDER_LINKEDIN)->where('external_id', $urn)->first();

        // a profile belongs to one project; moving it means detaching it first
        if ($existing && $existing->project_id !== null && $existing->project_id !== $project->id) {
            return $redirect->with('error', 'marketing.account_taken');
        }

        SocialAccount::updateOrCreate(
            ['provider' => SocialAccount::PROVIDER_LINKEDIN, 'external_id' => $urn],
            [
                'project_id' => $project->id,
                'connected_by' => $request->user()->id,
                'name' => $member['name'],
                'picture_url' => $member['picture'],
                'access_token' => $grant['token'],
                'token_expires_at' => $grant['expires_at'],
                'expiry_notified_at' => null,
            ],
        );

        return $redirect->with('success', 'marketing.linkedin_connected');
    }
}
