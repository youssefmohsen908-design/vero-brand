<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('vero:about', function () { $this->info('Vero'); })->purpose('Show Vero application information');

// Housekeeping so tables never grow without limit. Needs one scheduler process:
// `php artisan schedule:work` (Docker "scheduler" service) or a cron line `* * * * * php artisan schedule:run`.
Schedule::command('model:prune')->dailyAt('03:30')->onOneServer();
Schedule::command('auth:clear-resets')->hourly()->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->daily()->onOneServer();

// Release stock only for untouched or provider-confirmed expired checkout attempts.
Schedule::call(fn () => app(App\Services\OrderService::class)->cancelUnpaidCardOrders())->name('cancel-unpaid-card-orders')->everyFiveMinutes()->onOneServer();
