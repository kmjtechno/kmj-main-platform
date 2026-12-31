<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RegistrationBotGuardMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetPreferredLocale;
use App\Http\Middleware\StagingDeploymentEvidence;
use App\Http\Middleware\ThrottlePublicRegistration;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/commerce-sales.php',
            __DIR__.'/../routes/commerce-quotes.php',
            __DIR__.'/../routes/product-manager.php',
            __DIR__.'/../routes/operator-ops.php',
            __DIR__.'/../routes/kristi-admin.php',
            __DIR__.'/../routes/kristi-mobile.php',
            __DIR__.'/../routes/operator-directory.php',
            __DIR__.'/../routes/omnidesk-admin.php',
            __DIR__.'/../routes/omnidesk-desktop-link.php',
            __DIR__.'/../routes/model-fabric.php',
            __DIR__.'/../routes/kslp-public.php',
            __DIR__.'/../routes/codebridge-oauth.php',
            __DIR__.'/../routes/payments-webhooks.php',
        ],
        api: __DIR__.'/../routes/codebridge-api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/model-fabric-api.php');
            Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/model-fabric-audio.php');
            Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/omnidesk-settings-api.php');
            Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/kmj-mail-inbound-api.php');
            Route::middleware('api')->prefix('api')->group(__DIR__.'/../routes/kmj-product-mail-api.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        // OAuth machine endpoints authenticate with authorization codes/refresh tokens, not CSRF cookies.
        $middleware->validateCsrfTokens(except: ['oauth/token', 'oauth/register', 'mcp', 'webhooks/payments/*']);

        // Include stateless API, OAuth, JSON failures and the /up health endpoint.
        // Web-only middleware does not protect the /api/* and health route groups.
        $middleware->append(SecurityHeaders::class);

        // Do not add AddLinkHeadersForPreloadedAssets: its Link header grows with
        // every built asset and can overflow the web server header buffer (502).
        // @vite already writes the same preload tags into the HTML.
        $middleware->web(append: [
            HandleAppearance::class,
            SetPreferredLocale::class,
            HandleInertiaRequests::class,
            StagingDeploymentEvidence::class,
            ThrottlePublicRegistration::class,
            RegistrationBotGuardMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never flash payment credentials back into sessions on validation failures.
        $exceptions->dontFlash(['client_id', 'client_secret', 'webhook_secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
