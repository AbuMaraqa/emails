<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Laravel's own messages (validation, sign-in, password reset, pagination) have an Arabic text for
 * every English one: an admin never sees an English error on an Arabic page.
 */
class ArabicLaravelMessagesTest extends TestCase
{
    public function test_every_laravel_message_has_an_arabic_text(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $english = Arr::dot(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
            $arabic = is_file(lang_path("ar/{$file}.php")) ? Arr::dot(require lang_path("ar/{$file}.php")) : [];

            $missing = collect($english)
                ->reject(fn ($text, string $key) => str_starts_with($key, 'custom') || $key === 'attributes')
                ->filter(fn ($text, string $key) => ! preg_match('/\p{Arabic}/u', (string) ($arabic[$key] ?? '')))
                ->keys()
                ->all();

            $this->assertSame([], $missing, "Missing from lang/ar/{$file}.php");
        }
    }
}
