<?php

namespace App\Providers;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::looping(static function (Looping $event): void {
            if ($event->connectionName !== config('queue.default')
                || ! in_array('broadcasts', explode(',', (string) $event->queue), true)) {
                return;
            }

            static $lastHeartbeat = 0;
            $now = now()->getTimestamp();

            if ($now - $lastHeartbeat < 30) {
                return;
            }

            try {
                Cache::put('health:worker:last_seen', $now, now()->addSeconds(max(300, (int) config('health.heartbeat_max_age_seconds') + 30)));
                $lastHeartbeat = $now;
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });

        Queue::after(static function (JobProcessed $event): void {
            if ($event->job->getQueue() !== 'broadcasts') {
                return;
            }

            try {
                Cache::put('health:broadcast:last_success', microtime(true), now()->addDay());
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });

        Queue::failing(static function (JobFailed $event): void {
            if ($event->job->getQueue() !== 'broadcasts') {
                return;
            }

            try {
                Cache::put('health:broadcast:last_failure', microtime(true), now()->addDay());
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });
    }
}
