<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { Letter } from '@/lib/icons';
import { route } from '@/lib/route';

defineProps<{ showText: boolean }>();

const page = usePage();
const settings = computed(() => page.props.settings as { site_name: string } | null);
</script>

<template>
    <Link :href="route('dashboard')" class="flex min-w-0 items-center gap-2.5" :title="settings?.site_name">
        <!-- An icon in the panel color, then the site name from the system settings. -->
        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-white shadow-theme-sm">
            <Letter class="size-5" />
        </span>
        <span v-if="showText && settings" class="truncate text-[17px] font-bold tracking-tight text-gray-900 dark:text-white">{{ settings.site_name }}</span>
    </Link>
</template>
