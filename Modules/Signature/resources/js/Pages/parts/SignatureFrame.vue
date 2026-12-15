<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

import { t } from '@/lib/i18n';

import { FRAME_PADDING, signatureHeight } from './signatureHeight';

/**
 * A signature as a mail shows it: on white whatever the panel's theme is, or on dark when asked. The
 * frame is sandboxed with nothing allowed, so it runs no script and cannot reach the page.
 */
const props = withDefaults(defineProps<{ html: string; dir: 'rtl' | 'ltr'; dark?: boolean; minHeight?: number }>(), { dark: false, minHeight: 0 });

const frame = ref<HTMLIFrameElement>();
const width = ref(600);
let observer: ResizeObserver | undefined;

onMounted(() => {
    if (typeof ResizeObserver === 'undefined' || !frame.value) return;

    observer = new ResizeObserver(([entry]) => {
        if (entry.contentRect.width > 0) width.value = entry.contentRect.width;
    });
    observer.observe(frame.value);
});
onBeforeUnmount(() => observer?.disconnect());

const height = computed(() => Math.max(props.minHeight, signatureHeight(props.html, width.value)));

// The links are for the people who get the mail: here a click would leave the preview.
const page = computed(
    () =>
        `<!doctype html><html><head><meta charset="utf-8"><style>html{color-scheme:${props.dark ? 'dark' : 'light'}}a{pointer-events:none}</style></head>` +
        `<body dir="${props.dir}" style="margin:0;padding:${FRAME_PADDING}px;background:${props.dark ? '#1f1f1f' : '#ffffff'};">${props.html}</body></html>`,
);
</script>

<template>
    <iframe ref="frame" sandbox="" :srcdoc="page" :title="t('The signature')" tabindex="-1" :style="{ height: `${height}px` }" class="block w-full border-0" :class="dark ? 'bg-[#1f1f1f]' : 'bg-white'" />
</template>
