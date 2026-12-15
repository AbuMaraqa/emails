import type { InertiaForm } from '@inertiajs/vue3';
import { computed, inject, nextTick, onBeforeUnmount, provide, ref, shallowReactive, watch, type ComputedRef, type InjectionKey, type Ref } from 'vue';

/** Any form: the fields read it by name, the page keeps its own type. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type AnyForm = InertiaForm<any>;

/** The part of Inertia's precognitive form used here; missing on a form with no live check. */
interface LiveForm {
    touch?: (fields: string[]) => unknown;
    validate?: () => unknown;
    validating?: boolean;
    validator?: () => { touched: () => string[]; reset: (...names: string[]) => unknown };
}

/** Something a field sits in that has a name and may be closed: a language tab, a repeater's row. */
interface FieldGroup {
    label: () => string | undefined;
    open: () => void;
    parent: FieldGroup | null;
}

interface RegisteredField {
    name: string;
    label: () => string;
    root: () => HTMLElement | undefined;
    focus: () => Promise<void>;
}

/** One line of the summary. Without `focus` the error has no field on this page. */
export interface ErrorLine {
    key: string;
    label?: string;
    message: string;
    focus?: () => Promise<void>;
}

interface FormFields {
    live: boolean;
    /** The summary is on screen: it has already read the errors out. */
    summarised: Ref<boolean>;
    errors: ComputedRef<Record<string, string>>;
    lines: ComputedRef<ErrorLine[]>;
    errorOf: (name: string) => string | undefined;
    valueOf: (name: string) => unknown;
    isChecking: (name: string) => boolean;
    register: (field: RegisteredField) => () => void;
    check: (name: string) => void;
    forget: (name: string) => void;
}

const formKey: InjectionKey<FormFields> = Symbol('form fields');
const groupKey: InjectionKey<FieldGroup | null> = Symbol('field group');
const cardKey: InjectionKey<() => string | undefined> = Symbol('card title');

const FOCUSABLE = 'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])';

const isFile = (value: unknown): boolean => value instanceof File || (Array.isArray(value) && value.some((item) => item instanceof File));

/** AppForm's side: what the fields inside it share. */
export function provideFormFields(getForm: () => AnyForm): FormFields {
    const fields = shallowReactive(new Set<RegisteredField>());
    const checking = ref<string | null>(null);
    const live = typeof (getForm() as LiveForm).validate === 'function';

    const errors = computed<Record<string, string>>(() =>
        Object.fromEntries(
            Object.entries(getForm().errors as Record<string, string | string[] | undefined>)
                .filter(([, message]) => message)
                .map(([key, message]) => [key, Array.isArray(message) ? message[0] : message!]),
        ),
    );

    /** The field that shows an error: its own, or for `companies.0` the closest one above it. */
    function ownerOf(key: string): RegisteredField | undefined {
        return [...fields].filter((field) => key === field.name || key.startsWith(`${field.name}.`)).sort((a, b) => b.name.length - a.name.length)[0];
    }

    const lines = computed<ErrorLine[]>(() =>
        Object.entries(errors.value)
            .map(([key, message]) => ({ key, message, field: ownerOf(key) }))
            // In the order of the page; what has no field comes first.
            .sort((a, b) => {
                const [first, second] = [a.field?.root(), b.field?.root()];
                if (!first || !second) return Number(!!first) - Number(!!second);
                if (first === second) return 0;

                return first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
            })
            .map(({ key, message, field }) => ({ key, message, label: field?.label() || undefined, focus: field?.focus })),
    );

    const context: FormFields = {
        live,
        summarised: ref(false),
        errors,
        lines,
        errorOf: (name) => errors.value[name] ?? Object.entries(errors.value).find(([key]) => key.startsWith(`${name}.`) && ownerOf(key)?.name === name)?.[1],
        valueOf: (name) => name.split('.').reduce<unknown>((value, key) => (value as Record<string, unknown> | null | undefined)?.[key], getForm()),
        isChecking: (name) => checking.value === name && !!(getForm() as LiveForm).validating,
        register(field) {
            fields.add(field);

            return () => fields.delete(field);
        },
        // Every field left so far is asked about again: some rules look at two fields.
        check(name) {
            const form = getForm() as LiveForm;

            checking.value = name;
            form.touch?.(Array.isArray(context.valueOf(name)) ? [name, `${name}.*`] : [name]);
            form.validate?.();
        },
        forget(name) {
            const below = (key: string): boolean => key === name || key.startsWith(`${name}.`);
            const keys = Object.keys(errors.value).filter(below);
            const validator = (getForm() as LiveForm).validator?.();

            if (keys.length) getForm().clearErrors(...keys);
            validator?.touched().filter(below).forEach((key) => validator.reset(key));
        },
    };

    provide(formKey, context);
    // A form in a dialog inside a tab or a card is not named after them.
    provide(groupKey, null);
    provide(cardKey, () => undefined);

    return context;
}

/** The form around this component, if any. */
export function useFormFields(): FormFields | null {
    return inject(formKey, null);
}

/** Name what holds the fields below, and say how to open it (see FieldGroup.vue). */
export function provideFieldGroup(label: () => string | undefined, open: () => void): void {
    const parent = inject(groupKey, null);

    provide(groupKey, { label, open, parent });
}

/** A card's title names a field that has no label of its own. */
export function provideCardTitle(title: () => string | undefined): void {
    provide(cardKey, title);
}

function scrollAndFocus(root: HTMLElement, controlId?: string): void {
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    const control = controlId ? document.getElementById(controlId) : null;
    const target = control?.matches(FOCUSABLE) ? control : root.querySelector<HTMLElement>(FOCUSABLE);

    root.scrollIntoView({ block: 'center', behavior: reduced ? 'auto' : 'smooth' });

    // Nothing to focus (a locked field): the field itself, so a screen reader reads it.
    if (!target) root.tabIndex = -1;
    (target ?? root).focus({ preventScroll: true });
}

/**
 * One field of the form around it: its message, and the moments it is checked. Used by Field, Toggle
 * and Repeater; outside an AppForm, or without a name, it does nothing.
 */
export function useFormField(options: {
    name: () => string | undefined;
    label: () => string | undefined;
    root: Ref<HTMLElement | undefined>;
    controlId?: () => string | undefined;
}) {
    const form = useFormFields();
    const group = inject(groupKey, null);
    const cardTitle = inject(cardKey, () => undefined);

    const name = computed(() => (form ? options.name() : undefined));
    const value = computed(() => (form && name.value ? form.valueOf(name.value) : undefined));
    /** Compared as text: a list is another list on every change. */
    const snapshot = (): unknown => (isFile(value.value) ? value.value : JSON.stringify(value.value));
    let checked = snapshot();

    const error = computed(() => (form && name.value ? form.errorOf(name.value) : undefined));

    function label(): string {
        const groups: string[] = [];
        for (let current = group; current; current = current.parent) {
            const text = current.label();
            if (text) groups.push(text);
        }

        const own = options.label() ?? cardTitle() ?? '';

        return groups.length ? `${own} (${groups.join(', ')})`.trim() : own;
    }

    async function focus(): Promise<void> {
        for (let current = group; current; current = current.parent) current.open();
        await nextTick();

        // A tab shows its panel a moment after it is chosen; a hidden control takes no focus.
        for (let tries = 0; tries < 10 && options.root.value?.closest('[hidden]'); tries++) {
            await new Promise((resolve) => requestAnimationFrame(resolve));
        }

        if (options.root.value) scrollAndFocus(options.root.value, options.controlId?.());
    }

    let unregister: (() => void) | undefined;
    watch(
        name,
        (value) => {
            unregister?.();
            unregister = value && form ? form.register({ name: value, label, root: () => options.root.value, focus }) : undefined;
        },
        { immediate: true },
    );
    onBeforeUnmount(() => unregister?.());

    function check(): void {
        checked = snapshot();
        if (name.value) form?.check(name.value);
    }

    // A refused field is checked again as it changes. A file is not sent by a live check: choosing
    // another one drops its message, the save decides.
    watch(snapshot, () => {
        if (!form || !name.value || !error.value) return;

        if (isFile(value.value)) form.forget(name.value);
        else if (form.live) check();
    });

    return {
        error,
        isChecking: computed(() => !!(form && name.value && form.isChecking(name.value))),
        summarised: computed(() => form?.summarised.value ?? false),
        /** The focus left the field, not just one of its parts for another. */
        onLeave(event: FocusEvent): void {
            if (!form?.live || options.root.value?.contains(event.relatedTarget as Node | null)) return;
            if (!isFile(value.value) && snapshot() !== checked) check();
        },
        /** The user typed, in a form with no live check: the message speaks of the earlier value. */
        onEdit(): void {
            if (form && !form.live && name.value && error.value) form.forget(name.value);
        },
    };
}
