<script setup lang="ts">
import type { Component } from 'vue';

/** The top of a sign-in page: an icon tile, the title and a line under it. */
defineProps<{ title: string; intro?: string; icon: Component }>();
</script>

<template>
    <header class="mb-8">
        <span class="mb-6 flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 ring-1 ring-brand-100 dark:bg-brand-500/15 dark:text-brand-400 dark:ring-brand-500/20">
            <component :is="icon" class="size-6" aria-hidden="true" />
        </span>
        <h1 class="text-[1.75rem] leading-tight font-bold tracking-tight text-gray-900 dark:text-white">{{ title }}</h1>
        <p v-if="intro" class="mt-2 leading-7 text-muted">{{ intro }}</p>
    </header>
</template>
