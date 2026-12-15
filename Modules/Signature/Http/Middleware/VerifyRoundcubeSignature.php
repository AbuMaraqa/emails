<?php

namespace Modules\Signature\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets in only the Roundcube plugin: from an allowed address, with a request signed with the shared
 * secret, not older or newer than a minute, and once. The contract is docs/roundcube-api.md. The
 * answers are written here, not thrown: debug mode adds nothing to them, and a 401 never says which
 * check failed. That is in the activity log, without anything the request sent.
 */
class VerifyRoundcubeSignature
{
    /** Where the used nonces are kept in the cache. */
    public const NONCE_KEY = 'roundcube-nonce:';

    /** Seconds the two clocks may differ. */
    private const CLOCK_TOLERANCE = 60;

    /** Seconds a nonce is remembered: longer than its timestamp can be good for. */
    private const NONCE_LIFETIME = 300;

    /** Seconds between two entries about the same reason. */
    private const AUDIT_EVERY = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.roundcube.secret');

        if ($secret === '') {
            return $this->answer(404, 'Not Found');
        }

        if (! $this->isAllowedAddress($request)) {
            $this->audit($request, 'address');

            return $this->answer(403, 'Forbidden');
        }

        $reason = $this->refusal($request, $secret);

        if ($reason !== null) {
            $this->audit($request, $reason);

            return $this->answer(401, 'Unauthorized');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * The client behind the trusted proxy (TrustProxies), not nginx. An empty list allows nobody.
     */
    private function isAllowedAddress(Request $request): bool
    {
        $allowed = array_values(array_filter(array_map('trim', explode(',', (string) config('services.roundcube.allowed_ips')))));

        return $allowed !== [] && IpUtils::checkIp((string) $request->ip(), $allowed);
    }

    /**
     * Why the request is not the plugin's, or null. The nonce comes last: only a request that is
     * really signed uses one up.
     */
    private function refusal(Request $request, #[SensitiveParameter] string $secret): ?string
    {
        $timestamp = (string) $request->headers->get('X-Maraqa-Timestamp');
        $nonce = (string) $request->headers->get('X-Maraqa-Nonce');
        $signature = (string) $request->headers->get('X-Maraqa-Signature');

        if (preg_match('/\A[0-9]{10}\z/', $timestamp) !== 1 || preg_match('/\A[0-9a-f]{32}\z/', $nonce) !== 1 || preg_match('/\A[0-9a-f]{64}\z/', $signature) !== 1) {
            return 'headers';
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > self::CLOCK_TOLERANCE) {
            return 'time';
        }

        // The path as it was asked for: no host and no query string.
        $signed = implode("\n", [$request->getRealMethod(), $request->getPathInfo(), $timestamp, $nonce, hash('sha256', $request->getContent())]);

        if (! hash_equals(hash_hmac('sha256', $signed, $secret), $signature)) {
            return 'signature';
        }

        return Cache::add(self::NONCE_KEY.$nonce, true, self::NONCE_LIFETIME) ? null : 'repeated';
    }

    /**
     * One entry a minute for each reason, whatever the number of requests. Only the address is kept.
     */
    private function audit(Request $request, string $reason): void
    {
        if (! Cache::add('roundcube-refused:'.$reason, true, self::AUDIT_EVERY)) {
            return;
        }

        activity('Roundcube')
            ->event('roundcube-refused-'.$reason)
            ->withChanges(['attributes' => ['address' => $request->ip()]])
            ->log('A request from Roundcube was refused');
    }

    private function answer(int $status, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $status, ['Cache-Control' => 'no-store, private']);
    }
}
