import type { Method } from '@inertiajs/core';
import { useForm, type InertiaPrecognitiveForm } from '@inertiajs/vue3';

/** Pause between two live checks of one form, in milliseconds. */
const LIVE_CHECK_DELAY = 400;

/**
 * `useForm` for a form that is checked while it is filled: inside `AppForm`, a field with a `name`
 * asks the server's own FormRequest (Laravel Precognition) when the user leaves it. The save goes to
 * the same address: `form.submit(options)`.
 *
 *   const form = useAppForm('post', route('companies.store'), { name: '' });
 *
 * - What the server needs beside the fields (`company_id`) is added with `form.transform(...)` in
 *   setup, so live checks send it too.
 * - Files are never sent by a live check. A form with files that updates is a `post` with
 *   `_method: 'put'` in its data.
 * - Sign-in, passwords and codes use Inertia's plain `useForm`: no live check there.
 */
export function useAppForm<TForm extends object>(method: Method | (() => Method), url: string | (() => string), data: TForm): InertiaPrecognitiveForm<TForm> {
    // Inertia checks the field names of `TForm` against its own methods; a generic type cannot pass that check.
    const form = (useForm as unknown as (...args: unknown[]) => InertiaPrecognitiveForm<TForm>)(method, url, data);

    return form.setValidationTimeout(LIVE_CHECK_DELAY);
}
