<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReadinessCheck
{
    public function run(bool $includeChecks = true): array
    {
        $checks = [
            'database' => $this->database(),
            'cache' => $this->cache(),
        ];

        if ((bool) config('health.check_reverb', false)) {
            $checks['reverb'] = $this->reverb();
        }

        if ((bool) config('health.check_worker', false)) {
            $checks['worker'] = $this->heartbeat('health:worker:last_seen');
        }

        if ((bool) config('health.check_scheduler', false)) {
            $checks['scheduler'] = $this->heartbeat('health:scheduler:last_seen');
        }

        if ((bool) config('health.check_broadcast_queue', false)) {
            $checks['broadcast_queue'] = $this->broadcastQueue();
        }

        $result = ['ok' => ! in_array(false, $checks, true)];

        if ($includeChecks) {
            $result['checks'] = array_map(static fn (bool $ok): string => $ok ? 'ok' : 'failed', $checks);
        }

        return $result;
    }

    private function database(): bool
    {
        try {
            DB::connection()->select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cache(): bool
    {
        try {
            $key = 'health:cache:'.bin2hex(random_bytes(8));
            Cache::put($key, 'ok', 10);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);

            return $ok;
        } catch (Throwable) {
            return false;
        }
    }

    private function heartbeat(string $key): bool
    {
        try {
            $lastSeen = Cache::get($key);

            if (! is_numeric($lastSeen)) {
                return false;
            }

            return now()->getTimestamp() - (int) $lastSeen <= max(30, (int) config('health.heartbeat_max_age_seconds', 180));
        } catch (Throwable) {
            return false;
        }
    }

    private function broadcastQueue(): bool
    {
        try {
            $failure = Cache::get('health:broadcast:last_failure');

            if (! is_numeric($failure)) {
                return true;
            }

            $success = Cache::get('health:broadcast:last_success');
            if (is_numeric($success) && (int) $success >= (int) $failure) {
                return true;
            }

            $window = max(60, (int) config('health.broadcast_failure_window_seconds', 300));

            return now()->getTimestamp() - (int) $failure > $window;
        } catch (Throwable) {
            return false;
        }
    }

    private function reverb(): bool
    {
        $host = (string) config('health.reverb_host', '127.0.0.1');
        $port = (int) config('health.reverb_port', 8080);
        $scheme = strtolower((string) config('health.reverb_scheme', 'http'));
        $timeout = (float) config('health.socket_timeout_seconds', 1.0);
        $appKey = (string) config('reverb.apps.apps.0.key', '');
        $origin = (string) config('health.reverb_origin', config('app.url', 'http://localhost'));
        $serverPath = trim((string) config('health.reverb_path', ''), '/');

        if ($host === '' || $port < 1 || $appKey === '') {
            return false;
        }

        $transport = in_array($scheme, ['https', 'wss'], true) ? 'tls' : 'tcp';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
            ],
        ]);

        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $transport, $host, $port),
            $errorNumber,
            $errorMessage,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if (! is_resource($socket)) {
            return false;
        }

        stream_set_timeout($socket, max(1, (int) ceil($timeout)));
        $webSocketKey = base64_encode(random_bytes(16));
        $hostHeader = $port === 80 || $port === 443 ? $host : $host.':'.$port;
        $prefix = $serverPath !== '' ? '/'.$serverPath : '';
        $path = $prefix.'/app/'.rawurlencode($appKey).'?protocol=7&client=Laravel chat-health&version=1.0&flash=false';
        $request = implode("\r\n", [
            'GET '.$path.' HTTP/1.1',
            'Host: '.$hostHeader,
            'Origin: '.$origin,
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Key: '.$webSocketKey,
            'Sec-WebSocket-Version: 13',
            '',
            '',
        ]);

        @fwrite($socket, $request);
        $statusLine = @fgets($socket, 512);
        fclose($socket);

        return is_string($statusLine) && str_contains($statusLine, ' 101 ');
    }
}
