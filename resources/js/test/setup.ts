import { vi } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

/**
 * Inertia for component tests: the page props `t()` and `route()` read (no translations, the
 * admin's home route with the `ar` locale), a router whose calls a test can inspect, and a
 * `useForm` that records its submissions (`forms`, newest last) instead of sending them. Like
 * Inertia's, it checks fields live only when it is given where the form goes.
 */
export const page = {
    component: 'Core/Home/Index',
    url: '/ar/admin',
    props: {
        translations: {} as Record<string, string>,
        ziggy: {
            url: 'http://localhost',
            port: null,
            defaults: { locale: 'ar' },
            routes: {
                dashboard: { uri: '{locale}/admin', methods: ['GET', 'HEAD'], parameters: ['locale'] },
            },
        },
    },
};

export const router = {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    visit: vi.fn(),
    reload: vi.fn(),
    on: vi.fn(() => () => undefined),
};

/** What a component's `useForm` holds: its fields, errors, and the calls it made. */
export type FakeForm = Record<string, unknown> & {
    errors: Record<string, string>;
    processing: boolean;
    isDirty: boolean;
    submit: ReturnType<typeof vi.fn>;
    post: ReturnType<typeof vi.fn>;
    put: ReturnType<typeof vi.fn>;
    reset: ReturnType<typeof vi.fn>;
    clearErrors: ReturnType<typeof vi.fn>;
    transformed: ((data: Record<string, unknown>) => Record<string, unknown>) | null;
    data: () => Record<string, unknown>;
};

export const forms: FakeForm[] = [];

function useForm(...args: unknown[]): FakeForm {
    const defaults = args.at(-1) as Record<string, unknown>;
    const keys = Object.keys(defaults);
    const form = reactive({
        ...defaults,
        errors: {} as Record<string, string>,
        processing: false,
        isDirty: false,
        submit: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        reset: vi.fn((...fields: string[]) => {
            for (const key of fields.length ? fields : keys) form[key] = defaults[key];
        }),
        clearErrors: vi.fn((...fields: string[]) => {
            form.errors = Object.fromEntries(Object.entries(form.errors).filter(([key]) => fields.length > 0 && !fields.includes(key)));
        }),
        defaults: vi.fn(),
        transformed: null,
        transform(callback: (data: Record<string, unknown>) => Record<string, unknown>) {
            form.transformed = callback;
            return form;
        },
        data: () => Object.fromEntries(keys.map((key) => [key, form[key]])),
        ...(args.length === 3 ? { setValidationTimeout: () => form, touch: vi.fn(), validate: vi.fn(), validating: false, validator: () => ({ touched: () => [], reset: vi.fn() }) } : {}),
    }) as FakeForm;

    forms.push(form);

    return form;
}

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    router,
    useForm,
    Head: defineComponent({ setup: () => () => null }),
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup: (props, { slots }) => () => h('a', { href: props.href }, slots.default?.()),
    }),
}));
