<?php

namespace Modules\Signature\Support;

/**
 * The absolute address of an image inside a signature: from APP_URL whoever asks (a page, a job,
 * the console), and always https on the live site: mail clients load nothing else.
 */
final class PublicAddress
{
    public static function of(string $path): string
    {
        $root = rtrim((string) config('app.url'), '/');

        if (app()->isProduction()) {
            $root = preg_replace('~^http://~i', 'https://', $root);
        }

        return $root.'/'.ltrim($path, '/');
    }

    /**
     * Whether people outside can load the images: not from a copy of the site on someone's computer.
     */
    public static function isPublic(): bool
    {
        return str_starts_with(strtolower(self::of('')), 'https://');
    }
}
