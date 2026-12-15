<?php

namespace Modules\Employee\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectProfileRequest extends FormRequest
{
    /**
     * The route's `can` middleware checked the permission; the policy decides on this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('profileRequest'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'note' => __('Note to the employee'),
        ];
    }
}
