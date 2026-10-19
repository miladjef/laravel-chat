<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

final class ChatHistory
{
    private const CACHE_KEY = 'chat:lobby:history:v2';

    public function recent(?int $limit = null): array
    {
        try {
            $limit ??= (int) config('chat.history_limit', 50);
            $entries = $this->prune($this->entries());

            if ($entries === []) {
                Cache::forget(self::CACHE_KEY);

                return [];
            }

            $this->store($entries);

            return array_values(array_map(
                static fn (array $entry): array => $entry['payload'],
                array_slice($entries, -max(1, $limit)),
            ));
        } catch (Throwable) {
            return [];
        }
    }

    public function push(array $payload): void
    {
        $limit = max(1, (int) config('chat.history_limit', 50));
        $expiresAt = now()->addMinutes(max(1, (int) config('chat.history_ttl_minutes', 30)))->getTimestamp();

        $mutate = function () use ($payload, $limit, $expiresAt): void {
            $entries = $this->prune($this->entries());
            $entries[] = [
                'payload' => $payload,
                'expires_at' => $expiresAt,
            ];
            $entries = array_values(array_slice($entries, -$limit));
            $this->store($entries);
        };

        try {
            Cache::lock(self::CACHE_KEY.':lock', 3)->block(2, $mutate);
        } catch (Throwable) {
            try {
                $mutate();
            } catch (Throwable) {
                // History is best-effort. Message delivery must not depend on cache availability.
            }
        }
    }

    public function clear(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Cleanup is best-effort when the cache backend is unavailable.
        }
    }

    private function entries(): array
    {
        $entries = Cache::get(self::CACHE_KEY, []);

        if (! is_array($entries)) {
            return [];
        }

        return array_values(array_filter($entries, static function (mixed $entry): bool {
            return is_array($entry)
                && isset($entry['payload'], $entry['expires_at'])
                && is_array($entry['payload'])
                && is_numeric($entry['expires_at']);
        }));
    }

    private function prune(array $entries): array
    {
        $now = now()->getTimestamp();

        return array_values(array_filter(
            $entries,
            static fn (array $entry): bool => (int) $entry['expires_at'] > $now,
        ));
    }

    private function store(array $entries): void
    {
        if ($entries === []) {
            Cache::forget(self::CACHE_KEY);

            return;
        }

        $latestExpiry = max(array_map(
            static fn (array $entry): int => (int) $entry['expires_at'],
            $entries,
        ));
        $seconds = max(1, $latestExpiry - now()->getTimestamp());

        Cache::put(self::CACHE_KEY, $entries, $seconds);
    }
}
