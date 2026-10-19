<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AnonymousClient
{
    public static function networkFingerprint(?Request $request = null): string
    {
        $request ??= request();

        return self::hash((string) ($request->ip() ?: 'unknown'));
    }

    public static function sessionFingerprint(?Request $request = null): string
    {
        $request ??= request();
        $sessionId = $request->hasSession() ? (string) $request->session()->getId() : 'no-session';

        return self::hash($sessionId);
    }

    /** @deprecated Use networkFingerprint() when a network-wide key is intended. */
    public static function fingerprint(?Request $request = null): string
    {
        return self::networkFingerprint($request);
    }

    private static function hash(string $value): string
    {
        $key = (string) config('app.key', '');

        return hash_hmac('sha256', $value, $key !== '' ? $key : 'Laravel chat-chat');
    }
}
