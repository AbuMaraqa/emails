<?php

namespace Modules\Core\Traits;

/**
 * For a FormRequest whose `after()` hooks look at several fields. A form asks about the fields the
 * user has left so far (a live check, Laravel Precognition), and hears nothing about the others:
 * each hook adds an error only to a field isChecking() says yes to.
 */
trait ChecksLiveFields
{
    /**
     * Always true on a save, whatever its headers say.
     */
    protected function isChecking(string $field): bool
    {
        return ! $this->isPrecognitive() || $this->filterPrecognitiveRules([$field => []]) !== [];
    }
}
