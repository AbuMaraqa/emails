<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ConfigProvider } from 'reka-ui';
import { computed } from 'vue';

import ConfirmHost from '@/Components/ui/ConfirmHost.vue';
import Switch from '@/Components/ui/Switch.vue';
import Toasts from '@/Components/ui/Toasts.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { Letter, LogOut, Moon } from '@/lib/icons';
import { useDashboardTheme } from '@/lib/useDashboardTheme';
import { useLocales } from '@/lib/useLocales';
import { useThemeProvider } from '@/lib/useTheme';

/**
 * The employee area (/me): no sidebar and nothing of the admin. A simple header with the site's
 * name, the employee's name, the language, dark mode and sign out.
 */
const page = usePage();
const { isDarkMode, toggleTheme } = useThemeProvider();
useDashboardTheme();
const { locales, current, urlFor } = useLocales();

const dir = computed(() => page.props.dir as 'rtl' | 'ltr');
const siteName = computed(() => (page.props.settings as { site_name: string } | null)?.site_name || 'Maraqa Mail');
const user = computed(() => (page.props.auth as { user: { name: string } | null }).user);
const otherLocales = computed(() => locales.value.filter((locale) => locale.code !== current.value?.code));
</script>

<template>
    <ConfigProvider :dir="dir">
        <div class="min-h-screen bg-canvas text-ink">
            <header class="sticky top-0 z-40 border-b border-line bg-card/90 backdrop-blur-md">
                <div class="mx-auto flex h-header w-full max-w-5xl items-center gap-3 px-4 md:px-6">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-white shadow-theme-sm">
                        <Letter class="size-5" aria-hidden="true" />
                    </span>
                    <span class="hidden truncate text-[17px] font-bold tracking-tight text-gray-900 sm:block dark:text-white">{{ siteName }}</span>

                    <div class="ms-auto flex items-center gap-1.5 sm:gap-2">
                        <span v-if="user" class="hidden max-w-48 truncate text-sm font-medium text-muted md:block">{{ user.name }}</span>
                        <a
                            v-for="locale in otherLocales"
                            :key="locale.code"
                            :href="urlFor(locale.code)"
                            :hreflang="locale.code"
                            :lang="locale.code"
                            :class="buttonClasses({ variant: 'ghost', size: 'sm' })"
                        >
                            <img :src="`/images/flags/${locale.flag}.svg`" alt="" class="size-4 rounded-full object-cover" />{{ locale.native }}
                        </a>
                        <button type="button" :class="buttonClasses({ variant: 'ghost', size: 'sm' })" :aria-pressed="isDarkMode" @click="toggleTheme">
                            <Moon class="size-4" />
                            <span class="hidden sm:inline">{{ t('Dark mode') }}</span>
                            <Switch :model-value="isDarkMode" :aria-label="t('Dark mode')" tabindex="-1" class="pointer-events-none" />
                        </button>
                        <button type="button" :class="buttonClasses({ variant: 'secondary', size: 'sm' })" @click="router.post('/logout')">
                            <LogOut class="size-4 rtl:rotate-180" /><span class="hidden sm:inline">{{ t('Sign Out') }}</span>
                        </button>
                    </div>
                </div>
            </header>

            <main id="content" class="mx-auto w-full max-w-5xl px-4 py-6 md:px-6">
                <slot />
            </main>
            <Toasts />
            <ConfirmHost />
        </div>
    </ConfigProvider>
</template>
