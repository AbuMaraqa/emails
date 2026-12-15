import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import ImageUpload from '../ImageUpload.vue';

const limits = { max_kb: 1, types: ['image/png'], extensions: ['png'] };

async function choose(wrapper: ReturnType<typeof mount>, file: File): Promise<void> {
    const input = wrapper.get('input[type="file"]');
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
    await input.trigger('change');
}

describe('ImageUpload', () => {
    beforeEach(() => {
        URL.createObjectURL = vi.fn(() => 'blob:x');
        URL.revokeObjectURL = vi.fn();
    });

    it('refuses a file of another type or over the limit before it is sent', async () => {
        const wrapper = mount(ImageUpload, { props: { label: 'Logo', limits } });

        await choose(wrapper, new File(['x'], 'logo.svg', { type: 'image/svg+xml' }));
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        expect(wrapper.text()).toContain('This kind of file is not accepted. Choose one of: png.');

        await choose(wrapper, new File(['x'.repeat(1025)], 'logo.png', { type: 'image/png' }));
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        expect(wrapper.text()).toContain('This file is too large. The largest size is 1 KB.');
    });

    it('takes a good file and drops the earlier message', async () => {
        const wrapper = mount(ImageUpload, { props: { label: 'Logo', limits } });
        const good = new File(['x'], 'logo.png', { type: 'image/png' });

        await choose(wrapper, new File(['x'], 'logo.svg', { type: 'image/svg+xml' }));
        await choose(wrapper, good);

        expect(wrapper.emitted('update:modelValue')).toEqual([[good]]);
        expect(wrapper.text()).not.toContain('not accepted');
    });
});
