<?php

use App\Actions\CleanupStaleGuests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::call(static fn (): int => app(CleanupStaleGuests::class)())
    ->hourly()
    ->name('cleanup-stale-chat-guests')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::call(static function (): void {
    Cache::put('health:scheduler:last_seen', now()->getTimestamp(), now()->addSeconds(max(300, (int) config('health.heartbeat_max_age_seconds') + 60)));
})
    ->everyMinute()
    ->name('scheduler-heartbeat')
    ->onOneServer();
