<script setup lang="ts">
import { computed } from 'vue';

import { route } from '@/lib/route';
import { useLocales } from '@/lib/useLocales';

import SignatureFrame from '../../parts/SignatureFrame.vue';
import LayoutSketch from './LayoutSketch.vue';
import type { TemplateSettings } from './types';
import { useSignaturePreview } from './useSignaturePreview';

/** A layout drawn small with the company's own logo and colours, before there is a template. */
const props = defineProps<{ layout: string; companyId: number | null; settings: TemplateSettings }>();

const { current } = useLocales();
const locale = computed(() => current.value?.code ?? 'ar');
const dir = computed(() => (current.value?.dir === 'ltr' ? 'ltr' : 'rtl'));

const { html, failed } = useSignaturePreview(
    () => route('templates.preview-new'),
    () => ({ locale: locale.value, layout: props.layout, settings: props.settings, company_id: props.companyId }),
);
</script>

<template>
    <div class="relative h-60 overflow-hidden rounded-lg border border-gray-200 bg-white" aria-hidden="true">
        <div v-if="html" class="pointer-events-none absolute top-0 w-[135%] origin-top-left scale-[0.74] ltr:left-0 rtl:right-0 rtl:origin-top-right" inert>
            <SignatureFrame :html="html" :dir="dir" :min-height="330" />
        </div>
        <div v-else class="flex h-full items-center p-6" :class="{ 'animate-pulse': !failed }"><LayoutSketch :layout="layout" /></div>
    </div>
</template>
