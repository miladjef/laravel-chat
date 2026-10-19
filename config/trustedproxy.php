<?php

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    /*
     * Comma separated proxy IPs / CIDRs. "REMOTE_ADDR" trusts only the
     * immediate reverse proxy. Avoid "*" unless direct access to PHP is blocked.
     */
    'proxies' => $proxies !== '' ? $proxies : null,
];
