import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import { useAppForm } from '@/lib/useAppForm';
import { forms } from '@/test/setup';

import SettingsPanel from '../parts/SettingsPanel.vue';
import type { TemplateForm, TemplateFormOptions, TemplateSettings } from '../parts/types';

const choices = (...values: string[]) => values.map((value) => ({ value, label: value }));

const options: TemplateFormOptions = {
    layouts: ['photo-side', 'logo-side', 'compact'].map((value) => ({ value, label: value, description: '' })),
    fieldOptions: choices('photo', 'logo', 'job_title'),
    shapeOptions: choices('round', 'square'),
    sizeOptions: choices('small', 'normal', 'large'),
    limits: { slogan: 200, disclaimer: 600 },
    locales: [
        { code: 'ar', native: 'العربية', dir: 'rtl' },
        { code: 'en', native: 'English', dir: 'ltr' },
    ],
};

const settings = (): TemplateSettings => ({
    primary_color: null,
    secondary_color: '#112233',
    text_color: '#171B26',
    show: { photo: true, logo: true, job_title: true },
    photo_shape: 'round',
    name_size: 'normal',
    slogan: { ar: '', en: '' },
    disclaimer: { ar: '', en: '' },
    secondary_name: false,
});

const Page = defineComponent({
    setup() {
        const form = useAppForm<TemplateForm>('put', '/templates/1', { name: 'Main', layout: 'photo-side', is_locked: false, settings: settings() });

        return () => h(AppForm, { form }, () => h(SettingsPanel, { form, options, companyColors: { primary_color: '#1B2A5E', secondary_color: '#A88433' } }));
    },
});

describe('SettingsPanel', () => {
    const form = () => forms.at(-1) as unknown as TemplateForm;
    let page: ReturnType<typeof mount>;
    const field = (label: string) => page.findAll('label[for]').find((item) => item.text().startsWith(label))!;
    const control = (label: string) => page.get(`[id="${field(label).attributes('for')}"]`);

    beforeEach(() => {
        page = mount(Page, { attachTo: document.body });
    });

    it('writes each choice into the form', async () => {
        await page.get('input[type="radio"][value="logo-side"]').setValue();
        await control('job_title').trigger('click');
        await control('Name size').setValue('large');
        await control('Line under the signature (العربية)').setValue('نحو الأفضل');

        expect(form().layout).toBe('logo-side');
        expect(form().settings.show).toEqual({ photo: true, logo: true, job_title: false });
        expect(form().settings.name_size).toBe('large');
        expect(form().settings.slogan).toEqual({ ar: 'نحو الأفضل', en: '' });
    });

    it('shows the company colour while the template has none of its own', async () => {
        expect((control('Primary color').element as HTMLInputElement).value).toBe('#1B2A5E');
        expect((control('Secondary color').element as HTMLInputElement).value).toBe('#112233');

        // One of its own, then the company's again: it follows the company from then on.
        await control('Primary color').setValue('#FF0000');
        expect(form().settings.primary_color).toBe('#FF0000');
        for (const button of page.findAll('button').filter((item) => item.text() === 'Back to the company color')) await button.trigger('click');
        expect([form().settings.primary_color, form().settings.secondary_color]).toEqual([null, null]);
    });

    it('offers only what the layout can show', async () => {
        expect(field('photo')).toBeDefined();
        await page.get('input[type="radio"][value="compact"]').setValue();

        expect(field('photo')).toBeUndefined();
        expect(field('logo')).toBeUndefined();
        expect(field('Photo shape')).toBeUndefined();
        // Hidden, not lost: going back to the first layout brings the photo back.
        expect(form().settings.show.photo).toBe(true);
    });

    it('keeps the extra options folded until they are wanted', async () => {
        const folds = page.findAll('button[aria-expanded]');
        expect(folds.length).toBeGreaterThan(0);
        expect(folds.every((fold) => fold.attributes('aria-expanded') === 'false')).toBe(true);
        expect(control('Name size').isVisible()).toBe(false);

        await folds.at(-1)!.trigger('click');
        expect(control('Name size').isVisible()).toBe(true);
    });
});
