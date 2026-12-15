import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';

import { confirm } from './confirm';
import { t } from './i18n';

/** The open forms, each answering whether it holds changes that are not saved. */
const forms = new Set<() => boolean>();
let stopListening: (() => void) | null = null;
let confirmed = false;

const hasUnsaved = (): boolean => [...forms].some((isDirty) => isDirty());

/** A save and an action on the page itself keep the form (`preserveState`); these visits do not. */
function leavesPage(visit: PendingVisit): boolean {
    if (visit.prefetch) return false;

    return !visit.preserveState || visit.url.pathname === '/logout';
}

async function askThenVisit(visit: PendingVisit): Promise<void> {
    const leave = await confirm({
        title: t('Leave without saving?'),
        description: t('You have changes that are not saved. If you leave now, you lose them.'),
        confirmLabel: t('Leave without saving'),
        cancelLabel: t('Stay on the page'),
    });

    if (!leave) return;

    confirmed = true;
    router.visit(visit.url, visit);
    confirmed = false;
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (hasUnsaved()) event.preventDefault();
}

function listen(): () => void {
    const stopVisits = router.on('before', ({ detail: { visit } }) => {
        if (confirmed || !leavesPage(visit) || !hasUnsaved()) return;

        void askThenVisit(visit);

        return false;
    });
    window.addEventListener('beforeunload', onBeforeUnload);

    return () => {
        stopVisits();
        window.removeEventListener('beforeunload', onBeforeUnload);
    };
}

/**
 * Warn before the page is left while `isDirty()`: the app's own dialog for a visit inside the app, the
 * browser's for closing the tab. Returns how to stop. AppForm does this for its form.
 */
export function trackUnsaved(isDirty: () => boolean): () => void {
    forms.add(isDirty);
    stopListening ??= listen();

    return () => {
        forms.delete(isDirty);

        if (forms.size === 0) {
            stopListening?.();
            stopListening = null;
        }
    };
}
