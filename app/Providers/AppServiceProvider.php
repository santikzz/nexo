<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Prompt;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // passkeys are a second factor here, through the app's own routes
        // (routes/auth.php and routes/settings.php), never a passwordless login
        Passkeys::ignoreRoutes();
    }

    public function boot(): void
    {
        // force HTTPS redirect
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // disable json "data" key wrapping
        JsonResource::withoutWrapping();

        // short, stable names for the shared items in shares.shareable_type
        Relation::morphMap([
            'document' => Document::class,
            'folder' => Folder::class,
            'prompt' => Prompt::class,
        ]);

        // global permissions as gates, so routes can use can:{permission}. there is
        // deliberately no Gate::before bypass: private content stays private for all.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->allows($permission));
        }

        // per form and not per ip: client ips are not trusted behind the proxy, so every
        // visitor would share one limit. answers save about once a second while typing
        RateLimiter::for('client-form', fn (Request $request) => Limit::perMinute(120)->by('client-form:'.$request->route('token')));

        // the api docs at /docs/api (scramble): for the people who may make api tokens
        Gate::define('viewApiDocs', fn (User $user) => $user->canUseApi());

    }
}
