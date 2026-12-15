<?php

namespace Tests\Unit\Mail;

use Modules\Mail\Interfaces\MailServerProviderInterface;
use Modules\Mail\Services\Providers\ManualProvider;
use Modules\Mail\Support\ProviderResult;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * ManualProvider means "no server API": every operation answers `unsupported` and touches nothing.
 */
class ManualProviderTest extends TestCase
{
    public function test_manual_provider_answers_unsupported_for_every_method(): void
    {
        $this->assertInstanceOf(ManualProvider::class, app(MailServerProviderInterface::class));

        $provider = new ManualProvider;
        $methods = (new ReflectionClass(MailServerProviderInterface::class))->getMethods(ReflectionMethod::IS_PUBLIC);

        $this->assertSame(
            ['testConnection', 'listDomains', 'listMailboxes', 'getMailbox', 'createMailbox', 'updateMailbox', 'suspendMailbox',
                'activateMailbox', 'resetMailboxPassword', 'deleteMailbox', 'getMailboxQuota'],
            array_map(fn (ReflectionMethod $method) => $method->getName(), $methods),
        );

        foreach ($methods as $method) {
            $arguments = array_map(fn (\ReflectionParameter $parameter) => match ((string) $parameter->getType()) {
                'array' => [],
                '?int', 'int' => 1,
                default => 'shadi@mazayaco.ps',
            }, $method->getParameters());

            $result = $provider->{$method->getName()}(...$arguments);

            $this->assertInstanceOf(ProviderResult::class, $result, $method->getName());
            $this->assertTrue($result->isUnsupported(), $method->getName());
            $this->assertFalse($result->isSuccess(), $method->getName());
            $this->assertSame($method->getName(), $result->operation);
            $this->assertSame([], $result->data);
        }

        $this->assertTrue(ProviderResult::success(['id' => 7])->isSuccess());
        $this->assertSame(['id' => 7], ProviderResult::success(['id' => 7])->data);
        $this->assertFalse(ProviderResult::failed('Timeout')->isSuccess());
        $this->assertFalse(ProviderResult::failed('Timeout')->isUnsupported());
        $this->assertSame('Timeout', ProviderResult::failed('Timeout')->message);
    }
}
