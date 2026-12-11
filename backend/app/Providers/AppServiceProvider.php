<?php

namespace App\Providers;

use App\Models\Complaint;
use App\Models\Order;
use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\IpUtils;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Behind a TLS-terminating proxy every generated link (assets, redirects, signed URLs) must be https.
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // ---- Rate limiting ------------------------------------------------------------------------------------
        // Never "one IP = one person": people share IPs (mobile NAT, offices, a CDN). Full design: docs/RATE-LIMITING.md.
        $allowed = fn (Request $r): bool => ($ips = config('vero.rate_limit_allow_ips')) && $ips !== [] && IpUtils::checkIp((string) $r->ip(), $ips);
        $visitor = fn (Request $r): string => sha1($r->ip() . '|' . substr((string) $r->userAgent(), 0, 200) . '|' . substr((string) $r->header('Accept-Language'), 0, 60));

        // Whole site: signed-in users per account; guests per visitor + one very high ceiling per IP (blocks single-machine floods).
        RateLimiter::for('global', function (Request $r) use ($allowed, $visitor) {
            if ($r->is('robots.txt', 'sitemap.xml', 'favicon.svg') || $allowed($r)) {
                return Limit::none();
            }
            if ($user = $r->user()) {
                return Limit::perMinute(max(1, (int) config('vero.user_rate_limit', 1200)))->by('u|' . $user->getAuthIdentifier());
            }
            $guest = max(1, (int) config('vero.global_rate_limit', 600));
            $limits = [Limit::perMinute($guest)->by('v|' . $visitor($r))];
            if (($ceiling = (int) config('vero.ip_rate_limit', 6000)) > 0) {
                $limits[] = Limit::perMinute(max($ceiling, $guest))->by('ip|' . $r->ip());
            }

            return $limits;
        });

        // Brute-force protection: limits per account (phone) AND per IP, so neither a single attacker guessing one
        // password list nor one IP spraying many accounts gets far. The per-account limit is the strict one.
        $perAccount = fn (Request $r, int $accountMax, int $ipMax) => [
            Limit::perMinute($accountMax)->by('acct|' . Phone::normalize((string) $r->input('phone'))),
            Limit::perMinute($ipMax)->by('ip|' . $r->ip()),
        ];
        RateLimiter::for('login', fn (Request $r) => $allowed($r) ? Limit::none() : $perAccount($r, 5, max(5, (int) config('vero.login_ip_rate_limit', 60))));
        RateLimiter::for('admin-login', fn (Request $r) => $perAccount($r, 4, 10));
        RateLimiter::for('admin-code', fn (Request $r) => [
            Limit::perMinute(6)->by('account|' . ($r->session()->get('admin_2fa_pending.id') ?? $r->ip())),
            Limit::perMinute(30)->by('ip|' . $r->ip()),
        ]);

        // Sign-up: per IP but roomy enough for a shop, an office or a campus behind one address (the "human" check also runs).
        RateLimiter::for('register', fn (Request $r) => $allowed($r) ? Limit::none() : Limit::perMinute(max(1, (int) config('vero.register_ip_rate_limit', 20)))->by('reg|' . $r->ip()));

        // Chat assistant: per signed-in user or per guest browser, plus a high ceiling per IP.
        RateLimiter::for('assistant', function (Request $r) use ($allowed, $visitor) {
            if ($allowed($r)) {
                return Limit::none();
            }
            $max = max(1, (int) config('vero.assistant_rate_limit', 30));
            if ($user = $r->user()) {
                return Limit::perMinute($max)->by('u|' . $user->getAuthIdentifier());
            }

            return [Limit::perMinute($max)->by('v|' . $visitor($r)), Limit::perMinute($max * 10)->by('ip|' . $r->ip())];
        });

        // Counters shown next to the sidebar links of the admin panel.
        View::composer('layouts.admin', function ($view) {
            $user = auth()->user();
            $view->with([
                'navPending' => $user?->hasPermission('orders.view') ? Order::where('status', 'pending')->count() : 0,
                'navComplaints' => $user?->hasPermission('complaints.manage') ? Complaint::where('status', 'open')->count() : 0,
            ]);
        });
    }
}
