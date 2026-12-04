<?php

$trustedProxiesEnv = trim((string) env('TRUSTED_PROXIES', '127.0.0.1,::1'));

if ($trustedProxiesEnv === '') {
    $proxies = ['127.0.0.1', '::1'];
} elseif ($trustedProxiesEnv === '*' || $trustedProxiesEnv === '**') {
    $proxies = $trustedProxiesEnv;
} else {
    $proxies = array_values(array_filter(array_map('trim', explode(',', $trustedProxiesEnv))));
}

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set trusted reverse-proxy IP addresses, CIDR ranges, or '*' / '**' via
    | TRUSTED_PROXIES. Defaults to local loopback so untrusted clients cannot
    | spoof X-Forwarded-* headers when exposed directly.
    |
    */
    'proxies' => $proxies,
];
