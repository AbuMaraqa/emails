<script setup lang="ts">
import { ref } from 'vue';

import { t } from '@/lib/i18n';
import { CircleAlert, CircleCheck, X } from '@/lib/icons';

export interface ImportResult {
    created: number;
    updated: number;
    errors: { line: number; message: string }[];
}

/** What the last import did, with the lines it left out. Shown once, after the import. */
defineProps<{ result: ImportResult }>();

const visible = ref(true);
</script>

<template>
    <section v-if="visible" class="mb-4 rounded-xl border border-line bg-card shadow-card" role="status">
        <header class="flex items-start gap-3 px-5 py-4">
            <CircleAlert v-if="result.errors.length" class="mt-0.5 size-5 shrink-0 text-warning-500" />
            <CircleCheck v-else class="mt-0.5 size-5 shrink-0 text-success-500" />
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ t('Import result') }}</h2>
                <p class="mt-0.5 text-sm text-muted">
                    {{ t(':created added, :updated updated, :failed lines left out.', { created: result.created, updated: result.updated, failed: result.errors.length }) }}
                </p>
            </div>
            <button type="button" class="rounded p-1 text-muted hover:bg-surface hover:text-ink" :aria-label="t('Close')" @click="visible = false">
                <X class="size-4" />
            </button>
        </header>
        <div v-if="result.errors.length" class="max-h-72 overflow-y-auto border-t border-line">
            <table class="w-full text-sm">
                <thead class="bg-gray-50/80 text-[13px] text-gray-500 dark:bg-white/[0.02] dark:text-gray-400">
                    <tr>
                        <th class="w-24 px-5 py-2 text-start font-medium">{{ t('Line') }}</th>
                        <th class="px-5 py-2 text-start font-medium">{{ t('Why it was left out') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="error in result.errors" :key="error.line" class="border-t border-line">
                        <td class="tabular px-5 py-2">{{ error.line }}</td>
                        <td class="px-5 py-2 text-gray-700 dark:text-gray-300">{{ error.message }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
