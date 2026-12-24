<?php

use App\Http\Middleware\EnsureApiAccess;
use App\Http\Middleware\EnsureVaultUnlocked;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\TrackLastActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/dashboard.php',
        ],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // telegram proves itself with a secret header (TelegramWebhookController)
        // the forms clients fill in have no session: the secret token of the link is the key
        $middleware->validateCsrfTokens(except: ['telegram/webhook', 'f/*']);

        // tls ends at the proxy. trust only its scheme header, so request urls (like the
        // intended url after login) keep https. client ip headers stay untrusted.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            TrackLastActivity::class,
        ]);

        // register spatie role/permission middlewares
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'vault.unlocked' => EnsureVaultUnlocked::class,
            'api.access' => EnsureApiAccess::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        // api and mcp clients get json errors (401, 403, 404, 422), never a redirect to the login page
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson());
    })->create();
