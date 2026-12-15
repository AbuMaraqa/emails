<?php

namespace Modules\Mail\Services\Providers;

use Modules\Mail\Interfaces\MailServerProviderInterface;
use Modules\Mail\Support\ProviderResult;

/**
 * "No server API": the platform only records mailboxes. Every operation answers unsupported and
 * touches nothing.
 */
class ManualProvider implements MailServerProviderInterface
{
    public function testConnection(): ProviderResult
    {
        return ProviderResult::unsupported('testConnection');
    }

    public function listDomains(): ProviderResult
    {
        return ProviderResult::unsupported('listDomains');
    }

    public function listMailboxes(string $domain): ProviderResult
    {
        return ProviderResult::unsupported('listMailboxes');
    }

    public function getMailbox(string $email): ProviderResult
    {
        return ProviderResult::unsupported('getMailbox');
    }

    public function createMailbox(string $email, array $attributes = []): ProviderResult
    {
        return ProviderResult::unsupported('createMailbox');
    }

    public function updateMailbox(string $email, array $attributes = []): ProviderResult
    {
        return ProviderResult::unsupported('updateMailbox');
    }

    public function suspendMailbox(string $email): ProviderResult
    {
        return ProviderResult::unsupported('suspendMailbox');
    }

    public function activateMailbox(string $email): ProviderResult
    {
        return ProviderResult::unsupported('activateMailbox');
    }

    public function resetMailboxPassword(string $email, #[\SensitiveParameter] string $password): ProviderResult
    {
        return ProviderResult::unsupported('resetMailboxPassword');
    }

    public function deleteMailbox(string $email): ProviderResult
    {
        return ProviderResult::unsupported('deleteMailbox');
    }

    public function getMailboxQuota(string $email): ProviderResult
    {
        return ProviderResult::unsupported('getMailboxQuota');
    }
}
