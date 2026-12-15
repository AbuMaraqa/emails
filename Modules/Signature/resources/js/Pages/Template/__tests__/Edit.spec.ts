import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';

import { confirm } from '@/lib/confirm';
import { forms, page } from '@/test/setup';

import Edit from '../Edit.vue';

vi.mock('@/lib/confirm', () => ({ confirm: vi.fn(async () => true) }));
vi.mock('@/Layouts/AdminLayout.vue', () => ({ default: defineComponent({ template: '<slot />' }) }));

const settings = {
    primary_color: null, secondary_color: null, text_color: '#171B26', show: { photo: true }, photo_shape: 'round', name_size: 'normal',
    slogan: { ar: '', en: '' }, disclaimer: { ar: '', en: '' }, secondary_name: false,
};

const props = {
    layouts: ['photo-side', 'logo-side', 'compact'].map((value) => ({ value, label: value, description: '' })),
    fieldOptions: [{ value: 'photo', label: 'Photo' }], shapeOptions: [], sizeOptions: [], limits: { slogan: 200, disclaimer: 600 },
    locales: [{ code: 'ar', native: 'العربية', dir: 'rtl' as const }],
    template: {
        id: 7, name: 'Main', layout: 'photo-side', layout_label: '', company: 'Mazaya', company_id: 1, is_shared: false, is_locked: false, is_in_use: true,
        status: 0, status_label: 'Draft', version: null, published_at: null, has_unpublished_changes: true, settings,
    },
    versions: [], can: { update: true, publish: true, assign: false, duplicate: true, delete: true }, affectedAccounts: 3,
    company: { id: 1, name: 'Mazaya', primary_color: '#1B2A5E', secondary_color: '#A88433' },
    assignments: null, departmentOptions: [], domainOptions: [], employeeOptions: [],
};

const routes: Record<string, unknown> = page.props.ziggy.routes;
for (const name of ['index', 'update', 'publish', 'preview', 'duplicate']) {
    routes[`templates.${name}`] = { uri: `{locale}/admin/templates/{template}/${name}`, methods: ['GET', 'POST', 'PUT'], parameters: ['locale', 'template'] };
}
routes['templates.index'] = { uri: '{locale}/admin/templates', methods: ['GET'], parameters: ['locale'] };

describe('the designer', () => {
    const send = vi.fn();

    beforeEach(() => {
        vi.useFakeTimers();
        vi.stubGlobal('fetch', send.mockReset().mockResolvedValue({ ok: true, json: async () => ({ html: '<table></table>', example: true }) }));
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('publishes the screen, and only once the preview shows it', async () => {
        const wrapper = mount(Edit, { props, global: { stubs: { teleport: true } } });
        const form = forms.find((item) => 'layout' in item)!;
        const button = () => wrapper.findAll('button').find((item) => item.text() === 'Publish')!;
        await flushPromises();
        expect(button().attributes('disabled')).toBeUndefined();

        await wrapper.get('input[type="radio"][value="compact"]').setValue();
        expect(button().attributes('disabled')).toBeDefined();

        await vi.advanceTimersByTimeAsync(300);
        expect(JSON.parse(send.mock.calls.at(-1)![1].body).layout).toBe('compact');
        expect(button().attributes('disabled')).toBeUndefined();

        await button().trigger('click');
        await flushPromises();
        expect(vi.mocked(confirm).mock.calls[0][0].description).toContain('Accounts whose signature changes: 3');
        // The whole form goes to the publish address: nothing else can be published.
        expect(form.post.mock.calls[0][0]).toContain('/templates/7/publish');
        expect(form.data().layout).toBe('compact');
    });
});
