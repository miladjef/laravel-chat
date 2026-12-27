<?php

use App\Http\Middleware\SecurityHeaders;
use App\Support\AnonymousClient;
use App\Support\ReadinessCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Health probes must not start a guest session or touch presence data.
$probe = static function (Request $request, ReadinessCheck $readiness) {
    $details = $request->routeIs('ready.details');
    $key = 'health:'.$request->route()->getName().':'.AnonymousClient::networkFingerprint($request);

    try {
        $hits = RateLimiter::hit($key, 60);
    } catch (Throwable) {
        return response()->json(['ok' => false], 503);
    }

    if ($hits > ($details ? 10 : 30)) {
        return response()->json(['ok' => false], 429, ['Retry-After' => 60]);
    }

    if ($details) {
        $token = (string) config('health.details_token', '');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 403);
    }

    $result = $readiness->run(includeChecks: $details);

    return response()->json($result, $result['ok'] ? 200 : 503);
};

Route::get('/ready', $probe)->name('ready')->middleware(SecurityHeaders::class);
Route::get('/ready/details', $probe)->name('ready.details')->middleware(SecurityHeaders::class);
