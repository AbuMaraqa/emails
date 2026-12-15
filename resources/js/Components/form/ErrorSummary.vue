<script setup lang="ts">
import { ref } from 'vue';

import type { ErrorLine } from '@/lib/formFields';
import { t } from '@/lib/i18n';
import { CircleAlert } from '@/lib/icons';

/**
 * What stopped the save, at the top of the form: one line per error, with the field's name. A line
 * takes the user to its field. AppForm shows it and gives it focus.
 */
defineProps<{ lines: ErrorLine[] }>();

const root = ref<HTMLElement>();

function focus(): void {
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    root.value?.focus({ preventScroll: true });
    root.value?.scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
}

defineExpose({ focus });
</script>

<template>
    <section
        ref="root"
        data-error-summary
        role="alert"
        tabindex="-1"
        class="flex w-full scroll-mt-20 items-start gap-3 rounded-xl border border-error-200 bg-error-50 px-4 py-3.5 text-sm text-error-800 outline-none focus-visible:outline-none dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-300"
    >
        <CircleAlert class="mt-0.5 size-5 shrink-0 text-error-600 dark:text-error-400" aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <p class="font-semibold">{{ lines.length === 1 ? t('Fix this error to continue') : t('Fix these errors to continue (:count)', { count: lines.length }) }}</p>
            <ul class="mt-1.5 space-y-0.5">
                <li v-for="line in lines" :key="line.key">
                    <button
                        v-if="line.focus"
                        type="button"
                        class="max-w-full rounded py-0.5 text-start underline-offset-4 hover:underline focus-visible:shadow-focus-ring focus-visible:outline-none"
                        @click="line.focus"
                    >
                        <span v-if="line.label" class="font-semibold">{{ line.label }}:</span> {{ line.message }}
                    </button>
                    <p v-else class="py-0.5">{{ line.message }}</p>
                </li>
            </ul>
        </div>
    </section>
</template>
