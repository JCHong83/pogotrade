<?php

// Behind a load balancer or proxy (Forge with a load balancer, Laravel Cloud,
// Cloudflare…), trust it so the app sees visitors' real IP addresses and the
// https scheme: visitor counting and rate limits depend on it.
// TRUSTED_PROXIES: "*" (any; only when the app is reachable through the proxy
// alone) or a comma-separated list of IPs / CIDR ranges. Empty: none.
$proxies = (string) env('TRUSTED_PROXIES', '');

return [
    'proxies' => match (true) {
        $proxies === '' => null,
        $proxies === '*' => '*',
        default => array_map('trim', explode(',', $proxies)),
    },
];
