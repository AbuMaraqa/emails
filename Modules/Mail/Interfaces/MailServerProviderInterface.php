<?php

namespace Modules\Mail\Interfaces;

use Modules\Mail\Support\ProviderResult;

/**
 * Talks to one mail server (spec 7.1). Every method answers a ProviderResult: success, failed or
 * unsupported. An adapter is built only on operations confirmed on the installed server; anything
 * else answers unsupported. A password is passed in, never stored, logged or returned.
 */
interface MailServerProviderInterface
{
    /**
     * Whether the server answers with the saved connection details.
     */
    public function testConnection(): ProviderResult;

    /**
     * The domains the server holds.
     */
    public function listDomains(): ProviderResult;

    /**
     * The mailboxes of one domain on the server.
     */
    public function listMailboxes(string $domain): ProviderResult;

    public function getMailbox(string $email): ProviderResult;

    /**
     * @param  array<string, mixed>  $attributes  e.g. quota_mb
     */
    public function createMailbox(string $email, array $attributes = []): ProviderResult;

    /**
     * @param  array<string, mixed>  $attributes  e.g. quota_mb
     */
    public function updateMailbox(string $email, array $attributes = []): ProviderResult;

    public function suspendMailbox(string $email): ProviderResult;

    public function activateMailbox(string $email): ProviderResult;

    public function resetMailboxPassword(string $email, #[\SensitiveParameter] string $password): ProviderResult;

    public function deleteMailbox(string $email): ProviderResult;

    public function getMailboxQuota(string $email): ProviderResult;
}
