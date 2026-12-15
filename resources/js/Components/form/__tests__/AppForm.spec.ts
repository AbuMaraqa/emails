import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { useForm } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';

import Card from '@/Components/ui/Card.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import { forms } from '@/test/setup';

import AppForm from '../AppForm.vue';
import ColorInput from '../ColorInput.vue';
import ImageUpload from '../ImageUpload.vue';
import MultiSelect from '../MultiSelect.vue';
import Repeater from '../Repeater.vue';
import SelectInput from '../SelectInput.vue';
import TextInput from '../TextInput.vue';
import Toggle from '../Toggle.vue';

enableAutoUnmount(afterEach);

const scrollIntoView = vi.fn();
Element.prototype.scrollIntoView = scrollIntoView;
globalThis.ResizeObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
};

type Data = Record<string, unknown>;

/** A form on the page, with the given fields inside AppForm. */
function page(data: Data, fields: (form: Data) => unknown[]): { wrapper: VueWrapper; form: (typeof forms)[number] } {
    const form = useForm(data as never) as unknown as Data;
    const wrapper = mount(
        defineComponent({ setup: () => () => h(AppForm, { form: form as never, onSubmit: () => undefined }, { default: () => fields(form) }) }),
        { attachTo: document.body },
    );

    return { wrapper, form: forms[forms.length - 1] };
}

/** The server refused a save. */
async function refuse(form: (typeof forms)[number], errors: Record<string, string>): Promise<void> {
    form.processing = true;
    await nextTick();
    form.errors = errors;
    form.processing = false;
    await flushPromises();
}

const summary = (wrapper: VueWrapper) => wrapper.find('[data-error-summary]');
const lines = (wrapper: VueWrapper) => summary(wrapper).findAll('li').map((line) => line.text().replace(/\s+/g, ' '));

describe('AppForm', () => {
    it('lists what is wrong at the top after a refused save, in the order of the page, and takes focus', async () => {
        const { wrapper, form } = page({ name: '', phone: '' }, () => [
            h(TextInput, { name: 'name', label: 'Name' }),
            h(TextInput, { name: 'phone', label: 'Phone' }),
        ]);

        expect(summary(wrapper).exists()).toBe(false);

        await refuse(form, { company: 'Choose a company first.', phone: 'The phone is wrong.', name: 'The name is required.' });

        expect(lines(wrapper)).toEqual(['Choose a company first.', 'Name: The name is required.', 'Phone: The phone is wrong.']);
        expect(summary(wrapper).attributes('role')).toBe('alert');
        expect(document.activeElement).toBe(summary(wrapper).element);
        expect(wrapper.find('form').element.firstElementChild).toBe(summary(wrapper).element);
    });

    it('stays quiet about an error that did not come from a save', async () => {
        const { wrapper, form } = page({ name: '' }, () => [h(TextInput, { name: 'name', label: 'Name' })]);

        form.errors = { name: 'The name is required.' };
        await flushPromises();

        expect(summary(wrapper).exists()).toBe(false);
        expect(wrapper.text()).toContain('The name is required.');
    });

    it('drops a line once its field is right, and the card with the last one', async () => {
        const { wrapper, form } = page({ name: '', phone: '' }, () => [
            h(TextInput, { name: 'name', label: 'Name' }),
            h(TextInput, { name: 'phone', label: 'Phone' }),
        ]);
        await refuse(form, { name: 'Required.', phone: 'Wrong.' });

        form.errors = { phone: 'Wrong.' };
        await flushPromises();
        expect(lines(wrapper)).toEqual(['Phone: Wrong.']);

        form.errors = {};
        await flushPromises();
        expect(summary(wrapper).exists()).toBe(false);

        // A later live error belongs under its field only.
        form.errors = { name: 'Required.' };
        await flushPromises();
        expect(summary(wrapper).exists()).toBe(false);
    });

    it('ties the message to its control', async () => {
        const { wrapper, form } = page({ name: '' }, () => [h(TextInput, { name: 'name', label: 'Name', hint: 'As on the card.' })]);
        const input = wrapper.get('input');
        const described = () => document.getElementById(input.attributes('aria-describedby') ?? '')?.textContent?.trim();

        expect(input.attributes('aria-invalid')).toBe('false');
        expect(described()).toBe('As on the card.');

        await refuse(form, { name: 'Required.' });
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(described()).toBe('Required.');
    });

    it('opens the tab of a field, named by its language, and focuses the field', async () => {
        const tabs = [{ value: 'ar', label: 'العربية' }, { value: 'en', label: 'English' }];
        const { wrapper, form } = page({ translations: { ar: { name: '' }, en: { name: '' } } }, () => [
            h(Tabs, { tabs }, Object.fromEntries(tabs.map(({ value }) => [value, () => h(TextInput, { name: `translations.${value}.name`, label: 'Name' })]))),
        ]);
        const english = () => wrapper.findAll('[role="tabpanel"]')[1];

        expect(english().attributes('data-state')).toBe('inactive');

        await refuse(form, { 'translations.en.name': 'Required.' });
        expect(lines(wrapper)).toEqual(['Name (English): Required.']);

        await summary(wrapper).get('button').trigger('click');
        await vi.waitFor(() => expect(document.activeElement).toBe(english().get('input').element));

        expect(english().attributes('data-state')).toBe('active');
        expect(scrollIntoView).toHaveBeenCalled();
    });

    it('opens a closed row of a repeater and names it', async () => {
        const { wrapper, form } = page({ links: [{ url: '' }, { url: 'x' }] }, (data) => [
            h(
                Repeater<{ url: string }>,
                { modelValue: data.links as { url: string }[], name: 'links', label: 'Links', newItem: () => ({ url: '' }), reorderable: false, collapsible: true, collapsed: true, itemLabel: (_item: unknown, index: number) => `Link ${index + 1}` },
                { item: ({ field }: { field: (name: string) => string }) => h(TextInput, { name: field('url'), label: 'URL' }) },
            ),
        ]);

        await refuse(form, { 'links.1.url': 'Wrong.', links: 'Too many.' });
        expect(lines(wrapper)).toEqual(['Links: Too many.', 'URL (Link 2): Wrong.']);

        await summary(wrapper).findAll('button')[1].trigger('click');
        await flushPromises();
        expect(document.activeElement).toBe(wrapper.findAll('input')[1].element);
    });

    it('forgets the errors of a list whose rows moved', async () => {
        const { wrapper, form } = page({ links: [{ url: '' }, { url: 'x' }] }, (data) => [
            h(
                Repeater<{ url: string }>,
                { modelValue: data.links as { url: string }[], 'onUpdate:modelValue': (rows: unknown) => (data.links = rows), name: 'links', newItem: () => ({ url: '' }), reorderable: false },
                { item: ({ field }: { field: (name: string) => string }) => h(TextInput, { name: field('url'), label: 'URL' }) },
            ),
        ]);
        await refuse(form, { 'links.1.url': 'Wrong.' });

        await wrapper.findAll('button').find((button) => button.attributes('aria-label') === 'Remove')!.trigger('click');
        await flushPromises();

        expect(form.clearErrors).toHaveBeenCalledWith('links.1.url');
        expect(wrapper.findAll('input')).toHaveLength(1);
    });

    it('reaches every kind of field, and lists an error on one choice under its list', async () => {
        const options = [{ value: 1, label: 'One' }, { value: 2, label: 'Two' }];
        const { wrapper, form } = page({ status: 1, companies: [1], color: '#000000', active: true, logo: null }, (data) => [
            h(SelectInput, { name: 'status', label: 'Status', options }),
            h(Card, { title: 'Companies' }, () => h(MultiSelect, { name: 'companies', options, modelValue: data.companies as number[] })),
            h(ColorInput, { name: 'color', label: 'Color', modelValue: '#000000' }),
            h(Toggle, { name: 'active', label: 'Active' }),
            h(ImageUpload, { name: 'logo', label: 'Logo' }),
        ]);

        await refuse(form, { status: 'A', 'companies.0': 'B', color: 'C', active: 'D', logo: 'E' });
        // A field with no label of its own takes the title of its card.
        expect(lines(wrapper)).toEqual(['Status: A', 'Companies: B', 'Color: C', 'Active: D', 'Logo: E']);
        expect(wrapper.findAll('[data-field] p').map((message) => message.text())).toEqual(['A', 'B', 'C', 'D', 'E']);

        const targets = ['select', 'input[role="combobox"]', 'input[type="text"][dir="ltr"]', '[role="switch"]', 'input[type="file"]'];
        for (const [index, target] of targets.entries()) {
            await summary(wrapper).findAll('button')[index].trigger('click');
            await flushPromises();
            expect(document.activeElement, target).toBe(wrapper.get(target).element);
        }
    });

    it('does not animate the scroll for people who asked for less motion', async () => {
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
        const { wrapper, form } = page({ name: '' }, () => [h(TextInput, { name: 'name', label: 'Name' })]);
        await refuse(form, { name: 'Required.' });
        await summary(wrapper).get('button').trigger('click');
        await flushPromises();

        expect(scrollIntoView).toHaveBeenLastCalledWith(expect.objectContaining({ behavior: 'auto' }));
        vi.unstubAllGlobals();
    });

    it('on a form with no live check, forgets a message when the user edits the field, not when the page empties it', async () => {
        const { wrapper, form } = page({ password: 'x' }, (data) => [h(TextInput, { name: 'password', label: 'Password', modelValue: data.password as string })]);
        await refuse(form, { password: 'Wrong.' });

        form.password = '';
        await flushPromises();
        expect(form.clearErrors).not.toHaveBeenCalled();

        await wrapper.get('input').setValue('y');
        expect(form.clearErrors).toHaveBeenCalledWith('password');
    });

    it('sends the form once while it is being saved', async () => {
        const submit = vi.fn();
        const form = useForm({ name: '' });
        const wrapper = mount(AppForm, { props: { form, onSubmit: submit } });

        await wrapper.get('form').trigger('submit');
        forms[forms.length - 1].processing = true;
        await wrapper.get('form').trigger('submit');

        expect(submit).toHaveBeenCalledTimes(1);
        expect(wrapper.get('form').attributes()).toHaveProperty('novalidate');
    });
});
