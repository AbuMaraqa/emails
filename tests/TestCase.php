<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\Mail\Interfaces\DnsResolverInterface;
use Tests\Fakes\FakeDnsResolver;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages live in modules; InertiaPagesExistTest checks them.
        config(["inertia.testing.ensure_pages_exist" => false]);

        // No test reads real DNS: a test that needs records binds its own FakeDnsResolver.
        $this->app->instance(DnsResolverInterface::class, new FakeDnsResolver);
    }
}
