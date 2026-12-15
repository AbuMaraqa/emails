import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { router } from '@/test/setup';

import { confirmState } from '../confirm';
import { trackUnsaved } from '../unsavedChanges';

type Before = (event: { detail: { visit: Record<string, unknown> } }) => boolean | void;

let before: Before;
let stopListening: ReturnType<typeof vi.fn>;
let release: (() => void)[] = [];

const visit = (options: Record<string, unknown> = {}) => ({ detail: { visit: { url: new URL('http://localhost/ar/admin/users'), method: 'get', preserveState: false, prefetch: false, only: [], ...options } } });
const closing = (): boolean => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));

beforeEach(() => {
    stopListening = vi.fn();
    router.visit.mockClear();
    router.on.mockImplementation(((_name: string, callback: Before) => {
        before = callback;
        return stopListening;
    }) as never);
    confirmState.open = false;
});

afterEach(() => {
    release.forEach((stop) => stop());
    release = [];
});

describe('unsaved changes', () => {
    it('lets the user go when nothing changed', () => {
        release.push(trackUnsaved(() => false));

        expect(before(visit())).not.toBe(false);
        expect(closing()).toBe(false);
        expect(confirmState.open).toBe(false);
    });

    it('asks before leaving for another page, and goes there once confirmed', async () => {
        release.push(trackUnsaved(() => true));

        expect(before(visit())).toBe(false);
        expect(confirmState.open).toBe(true);

        router.visit.mockImplementationOnce((url: URL) => {
            // The visit started again is let through.
            expect(before(visit({ url }))).not.toBe(false);
        });
        confirmState.resolve!(true);
        await flushPromises();

        expect(router.visit).toHaveBeenCalledTimes(1);
        expect(String(router.visit.mock.calls[0][0])).toBe('http://localhost/ar/admin/users');
        expect(before(visit())).toBe(false);
    });

    it('stays when the user changes their mind', async () => {
        release.push(trackUnsaved(() => true));

        before(visit());
        confirmState.resolve!(false);
        await flushPromises();

        expect(router.visit).not.toHaveBeenCalled();
    });

    it('lets a save, a check on the same page and a link read ahead pass', () => {
        release.push(trackUnsaved(() => true));

        expect(before(visit({ method: 'post', preserveState: true }))).not.toBe(false);
        expect(before(visit({ method: 'post', preserveState: 'errors' }))).not.toBe(false);
        expect(before(visit({ preserveState: true, only: ['table'] }))).not.toBe(false);
        expect(before(visit({ prefetch: true }))).not.toBe(false);
        expect(confirmState.open).toBe(false);
    });

    it('asks before switching company or signing out', () => {
        release.push(trackUnsaved(() => true));

        expect(before(visit({ method: 'put', preserveState: false }))).toBe(false);
        expect(before(visit({ method: 'post', preserveState: true, url: new URL('http://localhost/logout') }))).toBe(false);
    });

    it('warns when the tab is closed, until the form leaves the page', () => {
        const stop = trackUnsaved(() => true);
        const other = trackUnsaved(() => false);

        expect(closing()).toBe(true);
        stop();
        expect(closing()).toBe(false);
        other();
        expect(stopListening).toHaveBeenCalledTimes(1);
    });
});
