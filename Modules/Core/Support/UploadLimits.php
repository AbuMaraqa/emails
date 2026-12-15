<?php

namespace Modules\Core\Support;

use Illuminate\Support\Str;

/**
 * What a page needs to check a file when it is chosen, read from the FormRequest's own rules: the
 * limits are written once, and the server still checks the file on save.
 */
class UploadLimits
{
    /**
     * @param  list<mixed>  $rules
     * @return array{max_kb: ?int, types: list<string>, extensions: list<string>}
     */
    public static function from(array $rules): array
    {
        $max = self::values($rules, 'max')[0] ?? null;

        return [
            'max_kb' => $max === null ? null : (int) $max,
            'types' => self::values($rules, 'mimetypes'),
            'extensions' => self::values($rules, 'mimes'),
        ];
    }

    /**
     * @param  list<mixed>  $rules
     * @return list<string>
     */
    private static function values(array $rules, string $name): array
    {
        foreach ($rules as $rule) {
            if (is_string($rule) && Str::startsWith($rule, $name.':')) {
                return explode(',', Str::after($rule, ':'));
            }
        }

        return [];
    }
}
