<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class CleanupStaleGuests
{
    public function __invoke(): int
    {
        $cutoff = now()->subHours(max(1, (int) config('chat.guest_stale_hours', 24)));
        $deleted = 0;

        $stale = static function ($query) use ($cutoff): void {
            $query->where(function ($neverSeen) use ($cutoff) {
                $neverSeen->whereNull('last_seen_at')->where('created_at', '<', $cutoff);
            })->orWhere('last_seen_at', '<', $cutoff);
        };

        User::query()->where($stale)
            ->orderBy('id')
            ->chunkById(200, function ($users) use (&$deleted, $stale): void {
                foreach ($users as $user) {
                    if (Cache::has('chat:presence:'.$user->uuid)) {
                        continue;
                    }

                    // Recheck activity at deletion time, after fetching the chunk.
                    $deleted += User::query()->whereKey($user->getKey())->where($stale)->delete();
                }
            });

        return $deleted;
    }
}
