<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        // Paymob server-to-server callback: deliberately outside the "web" group (no session, no CSRF cookie,
        // no per-IP limit). It is protected by the HMAC signature check instead.
        then: function (): void {
            Illuminate\Support\Facades\Route::get('/internal/ready', App\Http\Controllers\ReadinessController::class);
            Illuminate\Support\Facades\Route::post('/webhooks/paymob', App\Http\Controllers\PaymobWebhookController::class)->name('paymob.webhook');
            Illuminate\Support\Facades\Route::post('/webhooks/stripe', App\Http\Controllers\StripeWebhookController::class)->name('stripe.webhook');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // TRUSTED_PROXIES: the reverse proxy / load balancer in front of the app ("*" only if the app is not reachable directly).
        $proxies = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1'))));
        // Which X-Forwarded-* headers to believe. The visitor IP (X-Forwarded-For) is trusted only when TRUSTED_PROXIES is an explicit
        // list of proxy IPs. With "*" (Docker) nginx has already resolved the real visitor into REMOTE_ADDR from the single header
        // Caddy sets (docker/nginx.conf), so X-Forwarded-For is ignored: a visitor can never choose their own IP.
        // Override with TRUST_FORWARDED_FOR=true|false when your setup differs (see docs/RATE-LIMITING.md).
        $trustFor = env('TRUST_FORWARDED_FOR');
        $trustFor = in_array($trustFor, [null, ''], true) ? ! in_array('*', $proxies, true) : filter_var($trustFor, FILTER_VALIDATE_BOOLEAN);
        $forwarded = Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PREFIX;
        $middleware->trustProxies(at: in_array('*', $proxies, true) ? '*' : $proxies, headers: $trustFor ? $forwarded | Request::HEADER_X_FORWARDED_FOR : $forwarded);

        $middleware->alias([
            'admin' => App\Http\Middleware\EnsureAdmin::class,
            'admin.ip' => App\Http\Middleware\RestrictAdminIp::class,
            'permission' => App\Http\Middleware\RequirePermission::class,
            'admin.locale' => App\Http\Middleware\AdminLocale::class,
            'human' => App\Http\Middleware\HumanCheck::class,
            'auth.session' => Illuminate\Session\Middleware\AuthenticateSession::class,
        ]);

        // Signed-out visitors of /admin go to the admin login, everyone else to the storefront login.
        $middleware->redirectGuestsTo(fn ($request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login'));

        $middleware->web(append: [SetLocale::class, SecurityHeaders::class, \App\Http\Middleware\EnforceAccountState::class, 'throttle:global']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code']);
    })
    ->create();

// Repository layout: the single .env lives in the repository root (next to docker-compose.yml). In Docker the variables come from
// the environment and this file does not exist, so nothing changes there.
if (is_file(dirname(__DIR__, 2) . '/.env') && ! is_file(dirname(__DIR__) . '/.env')) {
    $app->useEnvironmentPath(dirname(__DIR__, 2));
}

// Repository layout: database/ (migrations, seeders, factories) lives in the repository root, next to backend/.
// In the Docker image it is copied into the app folder instead, so the default path applies there.
if (is_dir(dirname(__DIR__, 2) . '/database/migrations') && ! is_dir(dirname(__DIR__) . '/database')) {
    $app->useDatabasePath(dirname(__DIR__, 2) . '/database');
}

return $app;
