<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Button from '@/Components/ui/Button.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

const props = defineProps<{
    status: number;
    home?: string;
    /** Why, when the server has a plain explanation (a suspended company). */
    message?: string | null;
}>();

const text = computed(() => ({
    title: {
        403: t('You do not have access to this page'),
        404: t('This page does not exist'),
        419: t('This page expired. Reload it and try again'),
        429: t('Too many requests. Wait a moment and try again'),
        503: t('The site is under maintenance'),
    }[props.status] ?? t('Something went wrong on our side'),
}));

/** A signed-in user can always leave: an employee on a 403 has no other way out. */
const page = usePage();
const signedIn = computed(() => Boolean((page.props.auth as { user?: unknown } | undefined)?.user));
</script>

<template>
    <Head :title="text.title" />
    <main class="flex min-h-screen flex-col items-center justify-center bg-surface px-4 text-center">
        <p class="tabular text-5xl font-semibold text-muted">{{ status }}</p>
        <h1 class="mt-3 text-lg font-semibold">{{ text.title }}</h1>
        <p v-if="message" class="mt-2 max-w-md text-sm text-muted">{{ message }}</p>
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
            <Button v-if="home" :href="home" external>{{ t('Back to home') }}</Button>
            <Button v-if="signedIn" @click="router.post(route('logout'))">{{ t('Sign Out') }}</Button>
        </div>
    </main>
</template>
