<script setup lang="ts">
/** A small drawing of a layout: where the photo, the logo and the lines go. */
defineProps<{ layout: string }>();
</script>

<template>
    <span class="flex h-14 w-full items-center gap-2 rounded-md bg-gray-50 px-2.5 dark:bg-white/5" aria-hidden="true">
        <span v-if="layout === 'photo-side'" class="size-7 shrink-0 rounded-full bg-brand-200 dark:bg-brand-400" />
        <span v-else-if="layout === 'logo-side'" class="h-5 w-8 shrink-0 rounded bg-brand-200 dark:bg-brand-400" />
        <span class="grid min-w-0 flex-1 gap-1" :class="{ 'border-s-2 border-brand-200 ps-2 dark:border-brand-400': layout !== 'compact' }">
            <span class="h-1.5 w-3/5 rounded-full bg-gray-400 dark:bg-gray-500" />
            <span class="h-1 w-full rounded-full bg-gray-300 dark:bg-gray-600" />
            <template v-if="layout !== 'compact'">
                <span class="h-1 w-4/5 rounded-full bg-gray-300 dark:bg-gray-600" />
                <span v-if="layout === 'photo-side'" class="h-1.5 w-5 rounded-sm bg-brand-200 dark:bg-brand-400" />
            </template>
        </span>
    </span>
</template>
