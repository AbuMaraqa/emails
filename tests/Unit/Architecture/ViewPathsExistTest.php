<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * `php artisan optimize` compiles every registered view folder and stops at one that does not exist.
 * Git keeps no empty folder, so a module without Blade views must not register one.
 */
class ViewPathsExistTest extends TestCase
{
    public function test_every_registered_view_folder_exists(): void
    {
        $missing = collect(app('view')->getFinder()->getHints())
            ->flatten()
            ->reject(fn (string $path) => is_dir($path))
            ->values()
            ->all();

        $this->assertSame([], $missing);
    }
}
