import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { copyHtml } from '@/lib/copyHtml';
import { router } from '@/test/setup';

import type { AccountSignature } from '../parts/types';
import { signatureText } from '../parts/signatureText';
import SignatureCard from '../parts/SignatureCard.vue';

vi.mock('@/lib/copyHtml', () => ({ copyHtml: vi.fn(), copyText: vi.fn() }));

const signature = (locale: 'ar' | 'en', name: string) => ({ locale, native: locale, dir: locale === 'ar' ? ('rtl' as const) : ('ltr' as const), html: `<table><tr><td>${name}</td></tr></table>` });
const account = (over: Partial<AccountSignature> = {}): AccountSignature => ({
    email: 'samer@mazayaco.ps', signatures: [signature('ar', 'سامر'), signature('en', 'Samer')], reason: null, images_public: true, ...over,
});

describe('SignatureCard', () => {
    const open = (accounts: AccountSignature[]) => mount(SignatureCard, { props: { accounts } });
    const button = (wrapper: ReturnType<typeof open>, text: string) => wrapper.findAll('button').find((item) => item.text() === text);

    beforeEach(() => vi.mocked(copyHtml).mockReset());

    it('copies the language that is shown, and says so only when it worked', async () => {
        vi.mocked(copyHtml).mockResolvedValue(true);
        const wrapper = open([account()]);

        await button(wrapper, 'en')!.trigger('click');
        await button(wrapper, 'Copy the signature')!.trigger('click');
        await flushPromises();

        expect(vi.mocked(copyHtml).mock.calls[0]).toEqual([signature('en', 'Samer').html, 'Samer']);
        expect(button(wrapper, 'Signature copied')).toBeDefined();
        // What to do with it now opens by itself.
        expect(wrapper.find('ol').isVisible()).toBe(true);
    });

    it('says what to do when the browser refuses', async () => {
        vi.mocked(copyHtml).mockResolvedValue(false);
        const wrapper = open([account()]);

        await button(wrapper, 'Copy the signature')!.trigger('click');
        await flushPromises();

        expect(button(wrapper, 'Signature copied')).toBeUndefined();
        expect(wrapper.get('[role="alert"]').text()).toContain('The browser did not allow copying.');
    });

    it('says why there is none, with the way to one', () => {
        const wrapper = open([account({ signatures: [], reason: { text: 'No signature yet.', action: { label: 'Create it', url: '/templates/add', method: 'get' } } })]);

        expect(wrapper.text()).toContain('No signature yet.');
        expect(wrapper.get('a').attributes('href')).toBe('/templates/add');
        expect(button(wrapper, 'Copy the signature')).toBeUndefined();
    });

    it('tries again from the page, and still shows an older signature', async () => {
        const reason = { text: 'The last changes could not be put in this signature.', action: { label: 'Try again', url: '/signatures/5/render', method: 'post' as const } };
        const wrapper = open([account({ reason })]);

        expect(wrapper.text()).toContain(reason.text);
        expect(button(wrapper, 'Copy the signature')).toBeDefined();

        await button(wrapper, 'Try again')!.trigger('click');
        expect(router.post.mock.calls[0].slice(0, 2)).toEqual(['/signatures/5/render', {}]);
    });

    it('warns that a local copy has no images for others', () => {
        const warning = 'This is a test copy of the site';

        expect(open([account()]).text()).not.toContain(warning);
        expect(open([account({ images_public: false })]).text()).toContain(warning);
    });
});

describe('signatureText', () => {
    it('gives one line for each row', () => {
        expect(signatureText('<table><tr><td><img alt="x"></td><td><table><tr><td>سامر</td></tr><tr><td>هاتف&nbsp; <a>123</a></td></tr></table></td></tr></table>')).toBe('سامر\nهاتف 123');
    });
});
