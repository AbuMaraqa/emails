<?php

namespace Modules\Signature\Http\Requests\Admin;

/**
 * Publishing from the designer sends the whole form: what the preview shows is what is published,
 * under the same rules as a save. Without it the saved draft is published as it is.
 */
class TemplatePublishRequest extends TemplateRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('publish', $this->route('template'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->has('settings') ? parent::rules() : ['revision' => self::REVISION_RULES];
    }
}
