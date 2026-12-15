import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, reactive, type EffectScope } from 'vue';

import type { PreviewRequest } from '../parts/types';
import { useSignaturePreview } from '../parts/useSignaturePreview';

const answer = (html: string, example = false) => ({ ok: true, json: async () => ({ html, example }) });

describe('useSignaturePreview', () => {
    const send = vi.fn();
    let scope: EffectScope;
    let request: PreviewRequest;

    const start = () => scope.run(() => useSignaturePreview(() => '/preview', () => request))!;
    const body = (call: number) => JSON.parse(send.mock.calls[call][1].body);

    beforeEach(() => {
        vi.useFakeTimers();
        vi.stubGlobal('fetch', send);
        send.mockReset().mockResolvedValue(answer('<p>first</p>', true));
        scope = effectScope();
        request = reactive({ locale: 'ar', layout: 'photo-side' });
    });

    afterEach(() => {
        scope.stop();
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('draws at once when the page opens', async () => {
        const preview = start();
        expect(preview.isCurrent.value).toBe(false);

        await flushPromises();

        expect(send).toHaveBeenCalledTimes(1);
        expect(body(0)).toEqual({ locale: 'ar', layout: 'photo-side' });
        expect(preview.html.value).toBe('<p>first</p>');
        expect(preview.example.value).toBe(true);
        expect(preview.isCurrent.value).toBe(true);
    });

    it('asks once for several quick changes, 300 ms after the last', async () => {
        const preview = start();
        await flushPromises();
        send.mockResolvedValue(answer('<p>second</p>'));

        for (const layout of ['logo-side', 'compact', 'photo-side', 'compact']) {
            request.layout = layout;
            await vi.advanceTimersByTimeAsync(200);
        }

        // Not drawn yet: the page must not publish what it has not shown.
        expect(preview.isCurrent.value).toBe(false);
        expect(send).toHaveBeenCalledTimes(1);

        await vi.advanceTimersByTimeAsync(100);
        expect(send).toHaveBeenCalledTimes(2);
        expect(body(1).layout).toBe('compact');
        expect(preview.html.value).toBe('<p>second</p>');
        expect(preview.isCurrent.value).toBe(true);
    });

    it('never shows an older answer over a newer one', async () => {
        const preview = start();
        await flushPromises();

        let slow!: (value: unknown) => void;
        send.mockReturnValueOnce(new Promise((resolve) => (slow = resolve)));
        request.layout = 'logo-side';
        await vi.advanceTimersByTimeAsync(300);

        send.mockResolvedValueOnce(answer('<p>newest</p>'));
        request.layout = 'compact';
        await vi.advanceTimersByTimeAsync(300);
        slow(answer('<p>late</p>'));
        await flushPromises();

        expect(preview.html.value).toBe('<p>newest</p>');
        expect(preview.isCurrent.value).toBe(true);
    });

    it('says when it could not draw, and tries again on request', async () => {
        send.mockResolvedValueOnce({ ok: false });
        const preview = start();
        await flushPromises();
        expect([preview.failed.value, preview.isCurrent.value]).toEqual([true, false]);

        preview.retry();
        await flushPromises();
        expect([preview.failed.value, preview.isCurrent.value]).toEqual([false, true]);
    });
});
