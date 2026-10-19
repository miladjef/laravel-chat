<?php

namespace App\Providers;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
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
        Queue::looping(static function (): void {
            static $lastHeartbeat = 0;
            $now = now()->getTimestamp();

            if ($now - $lastHeartbeat < 30) {
                return;
            }

            $lastHeartbeat = $now;

            try {
                Cache::put('health:worker:last_seen', $now, now()->addMinutes(5));
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });

        Queue::after(static function (JobProcessed $event): void {
            if ($event->job->getQueue() !== 'broadcasts') {
                return;
            }

            try {
                Cache::put('health:broadcast:last_success', now()->getTimestamp(), now()->addDay());
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });

        Queue::failing(static function (JobFailed $event): void {
            if ($event->job->getQueue() !== 'broadcasts') {
                return;
            }

            try {
                Cache::put('health:broadcast:last_failure', now()->getTimestamp(), now()->addDay());
            } catch (Throwable) {
                // Monitoring must never interrupt queue processing.
            }
        });
    }
}
