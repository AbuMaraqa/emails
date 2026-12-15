<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { t } from '@/lib/i18n';
import { Buildings, Letter, PenNewSquare } from '@/lib/icons';

/**
 * The sign-in pages. The form on one side; on the other a panel in the panel color with what the
 * platform runs. The name above the form is the one from the system settings.
 */
const page = usePage();
const name = computed(() => (page.props.settings as { site_name: string } | null)?.site_name || 'Maraqa Mail');
const year = new Date().getFullYear();
const features = [
    { icon: Buildings, label: 'Companies' },
    { icon: Letter, label: 'Mailboxes' },
    { icon: PenNewSquare, label: 'Signatures' },
];
</script>

<template>
    <main class="grid min-h-svh bg-white lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] dark:bg-gray-950">
        <div class="flex min-h-svh flex-col px-6 py-6 sm:px-10 lg:px-14 xl:px-20">
            <div class="flex items-center gap-2.5">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-500 text-white shadow-theme-sm">
                    <Letter class="size-5" aria-hidden="true" />
                </span>
                <span class="truncate text-lg font-bold tracking-tight text-gray-900 dark:text-white">{{ name }}</span>
            </div>

            <div class="flex flex-1 items-center justify-center py-12">
                <div class="w-full max-w-[26rem]">
                    <slot />
                </div>
            </div>

            <p class="text-center text-xs text-gray-400 lg:text-start dark:text-gray-500">© {{ year }} {{ name }}. {{ t('All rights reserved.') }}</p>
        </div>

        <!-- The brand side: the panel color and what the platform runs. -->
        <aside class="relative m-3 hidden overflow-hidden rounded-[2rem] bg-brand-900 lg:block">
            <div class="absolute inset-0 bg-gradient-to-br from-brand-700 via-brand-800 to-brand-950" />

            <div class="relative flex h-full flex-col justify-end p-10 xl:p-14">
                <div class="max-w-lg text-white">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-1.5 text-xs font-semibold tracking-wide ring-1 ring-white/20 backdrop-blur">
                        <span class="size-1.5 rounded-full bg-brand-200" aria-hidden="true" />
                        {{ t('Control panel') }}
                    </span>
                    <p class="mt-5 text-4xl leading-[1.25] font-bold xl:text-[2.75rem]">{{ t('Your companies\' email, in one place.') }}</p>
                    <p class="mt-4 text-base leading-8 text-white/75">{{ t('Manage the domains, the employees\' mailboxes and their email signatures, from any device.') }}</p>

                    <ul class="mt-8 flex flex-wrap gap-2.5">
                        <li v-for="feature in features" :key="feature.label" class="flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-medium ring-1 ring-white/15 backdrop-blur-md">
                            <component :is="feature.icon" class="size-[1.125rem] text-brand-200" aria-hidden="true" />
                            {{ t(feature.label) }}
                        </li>
                    </ul>
                </div>
            </div>
        </aside>
    </main>
</template>
