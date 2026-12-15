import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import MultiSelect from '@/Components/form/MultiSelect.vue';
import SelectInput from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';

import { useAppForm } from '../useAppForm';

// The real useForm: what the page sends to the server is what matters here.
vi.mock('@inertiajs/vue3', async (original) => {
    const { page, router } = await import('@/test/setup');

    return { ...(await original<typeof import('@inertiajs/vue3')>()), usePage: () => page, router };
});

enableAutoUnmount(afterEach);

interface Sent {
    method: string;
    url: string;
    only: string[];
    body: Record<string, unknown>;
}

let sent: Sent[] = [];
/** What the server answers: errors by field, or none. */
let answer: (request: Sent) => Record<string, string[]> = () => ({});

beforeEach(() => {
    vi.useFakeTimers();
    sent = [];
    answer = () => ({});
    vi.stubGlobal('fetch', async (url: string, init: RequestInit) => {
        const headers = new Headers(init.headers);
        const request = { method: init.method!, url: String(url), only: (headers.get('Precognition-Validate-Only') ?? '').split(','), body: JSON.parse(String(init.body)) as Record<string, unknown> };
        sent.push(request);
        const errors = answer(request);
        const failed = Object.keys(errors).length > 0;

        return new Response(failed ? JSON.stringify({ message: '', errors }) : null, {
            status: failed ? 422 : 204,
            headers: { Precognition: 'true', ...(failed ? { 'Content-Type': 'application/json' } : { 'Precognition-Success': 'true' }) },
        });
    });
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

async function settle(): Promise<void> {
    await vi.advanceTimersByTimeAsync(500);
    await flushPromises();
}

function mountForm() {
    const form = useAppForm('post', '/employees', { name: '', phone: '', status: 1, companies: [] as number[], photo: null as File | null });
    form.transform((data) => ({ ...data, company_id: 7 }));

    const wrapper = mount(
        defineComponent({
            setup: () => () =>
                h(AppForm, { form }, () => [
                    h(TextInput, { name: 'name', label: 'Name', modelValue: form.name, 'onUpdate:modelValue': (value) => (form.name = String(value)) }),
                    h(TextInput, { name: 'phone', label: 'Phone', modelValue: form.phone, 'onUpdate:modelValue': (value) => (form.phone = String(value)) }),
                    h(SelectInput, { name: 'status', label: 'Status', options: [{ value: 1, label: 'On' }, { value: 2, label: 'Off' }], modelValue: form.status, 'onUpdate:modelValue': (value) => (form.status = Number(value)) }),
                    h(MultiSelect, { name: 'companies', label: 'Companies', options: [], modelValue: form.companies }),
                ]),
        }),
        { attachTo: document.body },
    );
    const [name, phone] = wrapper.findAll('input');

    return { form, wrapper, name, phone };
}

describe('useAppForm', () => {
    it('asks the server about a field when the user leaves it, and shows its answer there', async () => {
        answer = () => ({ phone: ['Use numbers only.'] });
        const { wrapper, phone } = mountForm();

        await phone.setValue('abc');
        await settle();
        expect(sent).toHaveLength(0);

        await phone.trigger('focusout');
        await settle();

        expect(sent).toHaveLength(1);
        expect(sent[0]).toMatchObject({ method: 'POST', url: '/employees', only: ['phone'], body: { phone: 'abc', name: '', company_id: 7 } });
        expect(wrapper.text()).toContain('Use numbers only.');
        expect(phone.attributes('aria-invalid')).toBe('true');
        expect(wrapper.find('[data-error-summary]').exists()).toBe(false);
    });

    it('asks nothing about a field the user only walked through', async () => {
        const { name } = mountForm();

        await name.trigger('focusin');
        await name.trigger('focusout');
        await settle();

        expect(sent).toHaveLength(0);
    });

    it('takes the message away as soon as the value is right', async () => {
        answer = ({ body }) => (body.phone === 'abc' ? { phone: ['Use numbers only.'] } : ({} as Record<string, string[]>));
        const { form, wrapper, phone } = mountForm();

        await phone.setValue('abc');
        await phone.trigger('focusout');
        await settle();
        expect(form.errors.phone).toBe('Use numbers only.');

        await phone.setValue('022');
        await settle();
        expect(form.errors.phone).toBeUndefined();
        expect(wrapper.text()).not.toContain('Use numbers only.');
    });

    it('checks again a field refused by a save, even set back to its first value', async () => {
        const { form, name } = mountForm();

        await name.setValue('x');
        form.setError('name', 'Wrong.');
        await name.setValue('');
        await settle();

        expect(sent.at(-1)?.only).toEqual(['name']);
        expect(form.errors.name).toBeUndefined();
    });

    it('keeps asking about the fields already left, so fields that depend on each other stay right', async () => {
        const { phone, name } = mountForm();

        await phone.setValue('1');
        await phone.trigger('focusout');
        await settle();
        await name.setValue('A');
        await name.trigger('focusout');
        await settle();

        expect(sent.at(-1)?.only.sort()).toEqual(['name', 'phone']);
    });

    it('asks about a list and each of its choices', async () => {
        answer = () => ({ 'companies.1': ['Not yours.'] });
        const { form, wrapper } = mountForm();

        form.companies = [3, 4];
        await wrapper.get('input[role="combobox"]').trigger('focusout');
        await settle();

        expect(sent[0].only).toEqual(['companies', 'companies.*']);
        expect(wrapper.text()).toContain('Not yours.');
    });

    it('never sends a file with a live check', async () => {
        const { form, name } = mountForm();

        form.photo = new File(['x'], 'photo.png', { type: 'image/png' });
        await name.setValue('A');
        await name.trigger('focusout');
        await settle();

        expect(sent[0].body).not.toHaveProperty('photo');
    });
});
