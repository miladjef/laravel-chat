<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Ratchet\RFC6455\Messaging\Frame;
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
            try {
                $checks['reverb'] = $this->reverb();
            } catch (Throwable) {
                $checks['reverb'] = false;
            }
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
            if (is_numeric($success) && (float) $success >= (float) $failure) {
                return true;
            }

            $window = max(60, (int) config('health.broadcast_failure_window_seconds', 300));

            return now()->getTimestamp() - (float) $failure > $window;
        } catch (Throwable) {
            return false;
        }
    }

    private function reverb(): bool
    {
        $host = (string) config('health.reverb_host', '127.0.0.1');
        $port = (int) config('health.reverb_port', 8080);
        $scheme = strtolower((string) config('health.reverb_scheme', 'http'));
        $timeout = max(0.1, min(5.0, (float) config('health.socket_timeout_seconds', 1.0)));
        $deadline = microtime(true) + $timeout;
        $appKey = (string) config('reverb.apps.apps.0.key', '');
        $origin = (string) config('health.reverb_origin', config('app.url', 'http://localhost'));
        $serverPath = trim((string) config('health.reverb_path', ''), '/');

        if ($host === '' || $port < 1 || $port > 65535 || $appKey === ''
            || preg_match('/[\r\n]/', $host.$origin.$serverPath)) {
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
        $path = $prefix.'/app/'.rawurlencode($appKey).'?protocol=7&client=okkio-health&version=1.0&flash=false';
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

        try {
            if (@fwrite($socket, $request) !== strlen($request)) {
                return false;
            }

            return $this->handshakeAccepted($socket, $webSocketKey, $deadline);
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function handshakeAccepted($socket, string $key, float $deadline): bool
    {
        $buffer = '';
        $frame = new Frame;
        $upgraded = false;
        $received = 0;

        while ($received < 16384 && ($remaining = $deadline - microtime(true)) > 0) {
            $seconds = (int) $remaining;
            stream_set_timeout($socket, $seconds, max(1, (int) (($remaining - $seconds) * 1000000)));
            $chunk = @fread($socket, 4096);
            if ($chunk === false || $chunk === '') {
                return false;
            }
            $received += strlen($chunk);

            if (! $upgraded) {
                $buffer .= $chunk;
                if (! str_contains($buffer, "\r\n\r\n")) {
                    continue;
                }

                [$headers, $chunk] = explode("\r\n\r\n", $buffer, 2);
                $expected = base64_encode(sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
                if (! preg_match('~^HTTP/1\\.1 101(?: |\r)~', $headers)
                    || ! preg_match('/^Sec-WebSocket-Accept:[ \t]*(\S+)/mi', $headers, $match)
                    || ! hash_equals($expected, $match[1])) {
                    return false;
                }
                $upgraded = true;
            }

            $frame->addBuffer($chunk);
            if (! $frame->isCoalesced()) {
                continue;
            }

            if ($frame->isMasked() || ! $frame->isFinal() || $frame->getOpcode() !== Frame::OP_TEXT) {
                return false;
            }

            // Reverb can reject the key or origin after returning HTTP 101.
            $payload = json_decode($frame->getPayload(), true, 16, JSON_THROW_ON_ERROR);
            if (($payload['event'] ?? '') !== 'pusher:connection_established') {
                return false;
            }
            $data = json_decode($payload['data'] ?? '', true, 16, JSON_THROW_ON_ERROR);

            return is_string($data['socket_id'] ?? null) && $data['socket_id'] !== '';
        }

        return false;
    }
}
