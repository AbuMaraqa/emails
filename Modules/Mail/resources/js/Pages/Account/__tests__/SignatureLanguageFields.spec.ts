import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import SignatureLanguageFields from '../parts/SignatureLanguageFields.vue';

const locales = [
    { code: 'ar', native: 'العربية' },
    { code: 'en', native: 'English' },
];

describe('SignatureLanguageFields', () => {
    it('keeps the default among the chosen languages', async () => {
        const form = reactive({ signature_locales: ['ar'], default_signature_locale: 'ar' });
        const wrapper = mount(SignatureLanguageFields, { props: { form: form as never, locales } });

        // One language: nothing more to ask.
        expect(wrapper.findAll('select')).toHaveLength(1);

        await wrapper.get('select').setValue('both');
        expect(form).toEqual({ signature_locales: ['ar', 'en'], default_signature_locale: 'ar' });
        await wrapper.findAll('select')[1].setValue('en');
        expect(form.default_signature_locale).toBe('en');

        await wrapper.get('select').setValue('ar');
        expect(form).toEqual({ signature_locales: ['ar'], default_signature_locale: 'ar' });
    });
});
