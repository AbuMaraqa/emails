<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Info } from '@/lib/icons';

/** On a copy of the site on someone's computer: the images of a copied signature load from there. */
</script>

<template>
    <p class="flex items-start gap-2.5 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
        <Info class="mt-0.5 size-4.5 shrink-0" />{{ t('This is a test copy of the site: people you write to will not see the images. Copy your signature from the real site before you use it.') }}
    </p>
</template>
