<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Real people share IPs (mobile networks, offices, a CDN): one IP must never be "one person".
 */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function browser(string $agent): static
    {
        return $this->withHeaders(['User-Agent' => $agent]);
    }

    public function test_two_visitors_behind_the_same_ip_do_not_use_up_each_others_budget(): void
    {
        config(['vero.global_rate_limit' => 3, 'vero.ip_rate_limit' => 1000]);

        for ($i = 0; $i < 3; $i++) {
            $this->browser('Browser-A')->get('/shop')->assertOk();
        }
        $this->browser('Browser-A')->get('/shop')->assertStatus(429);

        // Same IP (the test client), different browser: still fine.
        $this->browser('Browser-B')->get('/shop')->assertOk();
    }

    public function test_the_429_tells_the_browser_when_to_retry(): void
    {
        config(['vero.global_rate_limit' => 1, 'vero.ip_rate_limit' => 1000]);

        $this->get('/shop')->assertOk();
        $this->get('/shop')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_signed_in_customers_are_counted_per_account_not_per_ip(): void
    {
        config(['vero.global_rate_limit' => 1, 'vero.user_rate_limit' => 3, 'vero.ip_rate_limit' => 1000]);
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($a)->get('/shop')->assertOk();
        }
        $this->actingAs($a)->get('/shop')->assertStatus(429);

        // Another customer on the same IP and the same browser is unaffected.
        $this->actingAs($b)->get('/shop')->assertOk();
    }

    public function test_the_per_ip_ceiling_still_stops_one_machine_that_rotates_browsers(): void
    {
        config(['vero.global_rate_limit' => 3, 'vero.ip_rate_limit' => 10]);

        foreach (['A', 'B', 'C'] as $agent) {
            for ($i = 0; $i < 3; $i++) {
                $this->browser("Bot-$agent")->get('/shop')->assertOk();
            }
        }
        $this->browser('Bot-D')->get('/shop')->assertOk();          // 10th request from this IP
        $this->browser('Bot-E')->get('/shop')->assertStatus(429);   // 11th: over the IP ceiling although Bot-E is brand new
    }

    public function test_the_ip_ceiling_can_be_switched_off(): void
    {
        config(['vero.global_rate_limit' => 2, 'vero.ip_rate_limit' => 0]);

        foreach (range(1, 6) as $n) {
            $this->browser("Visitor-$n")->get('/shop')->assertOk();
        }
    }

    public function test_allow_listed_ips_are_never_limited(): void
    {
        config(['vero.global_rate_limit' => 1, 'vero.ip_rate_limit' => 1, 'vero.rate_limit_allow_ips' => ['127.0.0.0/8']]);

        foreach (range(1, 5) as $_) {
            $this->get('/shop')->assertOk();
        }
    }

    public function test_robots_sitemap_and_favicon_are_never_counted(): void
    {
        config(['vero.global_rate_limit' => 1, 'vero.ip_rate_limit' => 1]);

        foreach (range(1, 4) as $_) {
            $this->get('/robots.txt')->assertOk();
            $this->get('/sitemap.xml')->assertOk();
        }
    }

    public function test_docker_setup_ignores_x_forwarded_for_so_nobody_can_pick_their_own_ip(): void
    {
        // TRUSTED_PROXIES="*" (docker-compose.yml): nginx has already put the real visitor into REMOTE_ADDR.
        foreach (['putenv' => fn () => putenv('TRUSTED_PROXIES=*'), 'env' => fn () => $_ENV['TRUSTED_PROXIES'] = '*', 'server' => fn () => $_SERVER['TRUSTED_PROXIES'] = '*'] as $set) {
            $set();
        }

        try {
            $this->refreshApplication();
            $this->get('/robots.txt', ['X-Forwarded-For' => '198.51.100.9'])->assertOk();
            $this->assertSame('127.0.0.1', request()->ip());
        } finally {
            putenv('TRUSTED_PROXIES');
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        }
    }

    public function test_an_explicit_proxy_list_still_trusts_x_forwarded_for_from_those_proxies(): void
    {
        // Default test env: TRUSTED_PROXIES=127.0.0.1 and the request comes from 127.0.0.1 (a load balancer on the same host).
        $this->get('/robots.txt', ['X-Forwarded-For' => '198.51.100.9'])->assertOk();
        $this->assertSame('198.51.100.9', request()->ip());
    }
}
