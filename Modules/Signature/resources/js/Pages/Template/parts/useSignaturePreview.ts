import { computed, onScopeDispose, readonly, ref, watch } from 'vue';

import { postJson } from '@/lib/postJson';

import type { PreviewRequest, PreviewResponse } from './types';

/** Pause after the last change before the server draws again, in milliseconds. */
const DELAY = 300;

/**
 * The signature as the server draws it for what is on the screen: at once when the page opens, then
 * a moment after each change. `isCurrent` is false from the first change until its drawing is shown:
 * nothing is published meanwhile.
 */
export function useSignaturePreview(url: () => string, request: () => PreviewRequest) {
    const html = ref('');
    const example = ref(false);
    const loading = ref(false);
    const failed = ref(false);

    let timer: ReturnType<typeof setTimeout> | undefined;
    let running: AbortController | undefined;

    async function load(): Promise<void> {
        clearTimeout(timer);
        running?.abort();
        const mine = (running = new AbortController());
        loading.value = true;

        try {
            const answer = await postJson<PreviewResponse>(url(), request(), mine.signal);
            if (mine.signal.aborted) return;

            html.value = answer.html;
            example.value = answer.example;
            failed.value = false;
        } catch {
            if (mine.signal.aborted) return;
            failed.value = true;
        }

        loading.value = false;
    }

    watch(
        () => `${url()} ${JSON.stringify(request())}`,
        () => {
            clearTimeout(timer);
            // An answer on its way is already about an older screen.
            running?.abort();
            loading.value = true;
            timer = setTimeout(load, DELAY);
        },
        { flush: 'sync' },
    );

    onScopeDispose(() => {
        clearTimeout(timer);
        running?.abort();
    });

    void load();

    return { html: readonly(html), example: readonly(example), loading: readonly(loading), failed: readonly(failed), isCurrent: computed(() => !loading.value && !failed.value), retry: load };
}
