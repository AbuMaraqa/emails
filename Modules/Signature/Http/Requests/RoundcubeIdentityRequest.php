<?php

namespace Modules\Signature\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Which mailbox the Roundcube plugin asks about. Read from the signed body only: the query string
 * is not signed.
 */
class RoundcubeIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mailbox' => ['required', 'string', 'max:255'],
        ];
    }

    public function validationData(): array
    {
        return ['mailbox' => $this->json('mailbox')];
    }

    /**
     * As the accounts keep it: lower case, no spaces around. Empty when there is none.
     */
    public static function mailboxOf(Request $request): string
    {
        $mailbox = $request->json('mailbox');

        return is_string($mailbox) ? Str::lower(trim($mailbox)) : '';
    }
}
