<?php

/**
 * Proxies whose X-Forwarded-* headers are believed (Laravel's TrustProxies middleware reads
 * `trustedproxy.proxies`). They carry the https scheme and the client address the sign-in limit
 * counts by, so trusting anyone would let a guesser dodge the limit with a made-up header.
 *
 * TRUSTED_PROXIES: a comma list of addresses or CIDR ranges. On the FastPanel server nginx calls the
 * site from the same machine: 127.0.0.1. Unset: trust none.
 */
return [
    'proxies' => filled($proxies = env('TRUSTED_PROXIES')) ? $proxies : null,
];
