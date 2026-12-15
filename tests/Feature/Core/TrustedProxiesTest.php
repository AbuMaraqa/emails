<?php

namespace Tests\Feature\Core;

use Tests\DatabaseTestCase;

/**
 * Behind FastPanel's nginx the site is called over plain HTTP with X-Forwarded-* headers. They are
 * believed only from TRUSTED_PROXIES: links stay https, and the sign-in limit counts the real client.
 */
class TrustedProxiesTest extends DatabaseTestCase
{
    public function test_a_trusted_proxy_keeps_links_on_https(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1']);

        $location = $this->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('http://id.example.test/ar/admin')
            ->assertRedirect()
            ->headers->get('Location');

        $this->assertSame('https://id.example.test/login', $location);
    }

    public function test_headers_from_anyone_else_are_ignored(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        for ($i = 1; $i <= 5; $i++) {
            $this->signIn("203.0.113.{$i}");
        }

        $this->signIn('203.0.113.99')->assertStatus(429);
    }

    public function test_the_sign_in_limit_counts_the_client_behind_a_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1']);

        for ($i = 1; $i <= 5; $i++) {
            $this->signIn('203.0.113.1');
        }

        $this->signIn('203.0.113.1')->assertStatus(429);
        $this->signIn('203.0.113.2')->assertSessionHasErrors('email');
    }

    public function test_the_proxies_come_from_the_environment(): void
    {
        $this->assertArrayHasKey('proxies', (array) config('trustedproxy'));
    }

    private function signIn(string $forwardedFor)
    {
        return $this->withHeader('X-Forwarded-For', $forwardedFor)
            ->post($this->siteUrl('/login'), ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }
}
