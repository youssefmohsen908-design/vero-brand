<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class ReadinessController extends Controller
{
    public function __invoke(): Response
    {
        try {
            DB::select('SELECT 1');
            $connections = [];
            if (config('session.driver') === 'redis') {
                $connections[] = config('session.connection') ?: 'default';
            }
            if (config('queue.default') === 'redis') {
                $connections[] = config('queue.connections.redis.connection');
            }
            foreach (['cache.default', 'cache.limiter'] as $setting) {
                $store = config($setting);
                if (config("cache.stores.{$store}.driver") === 'redis') {
                    $connections[] = config("cache.stores.{$store}.connection");
                }
            }
            foreach (array_unique($connections) as $connection) {
                if (Redis::connection($connection)->ping() === false) {
                    return response('not ready', 503)->header('Cache-Control', 'no-store');
                }
            }
        } catch (Throwable) {
            return response('not ready', 503)->header('Cache-Control', 'no-store');
        }

        return response('ready', 200)->header('Cache-Control', 'no-store');
    }
}
