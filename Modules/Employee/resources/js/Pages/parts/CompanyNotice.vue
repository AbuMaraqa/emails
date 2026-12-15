<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { t } from '@/lib/i18n';
import { CircleAlert } from '@/lib/icons';

/**
 * New records go into the current company. A Super Admin in "All companies" is told to pick one
 * before saving; the server's own `company` error is in the form's error summary.
 */
const page = usePage();
const noCompany = computed(() => page.props.currentCompany === null);
</script>

<template>
    <div v-if="noCompany" role="alert" class="mb-4 flex items-start gap-2.5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
        <CircleAlert class="mt-0.5 size-4.5 shrink-0" />
        <span>{{ t('Choose a company from the list at the top of the page before adding.') }}</span>
    </div>
</template>
