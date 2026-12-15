<script setup lang="ts">
import Field from '@/Components/form/Field.vue';
import { t } from '@/lib/i18n';

import LayoutPreview from './LayoutPreview.vue';
import LayoutSketch from './LayoutSketch.vue';
import type { LayoutOption, TemplateSettings } from './types';

/**
 * The three layouts to choose from: each drawn with the company's own logo and colours (`sample`, on
 * the add page), or as a small sketch beside the real preview.
 */
defineProps<{ layouts: LayoutOption[]; sample?: { companyId: number | null; settings: TemplateSettings } }>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <!-- Inside a plain block: straight in a card it would leave the start of the line to a label. -->
    <div><Field name="layout" :summary-label="t('Layout')">
        <div role="radiogroup" :aria-label="t('Layout')" class="grid gap-3" :class="sample ? 'lg:grid-cols-3' : 'grid-cols-3'">
            <label
                v-for="layout in layouts"
                :key="layout.value"
                class="relative cursor-pointer rounded-xl border-2 border-line bg-card transition-colors hover:border-brand-300 has-checked:border-brand-500 has-focus-visible:shadow-focus-ring dark:hover:border-brand-500/60 dark:has-checked:border-brand-400"
                :class="sample ? 'p-3' : 'p-2'"
            >
                <input v-model="model" type="radio" name="layout" :value="layout.value" class="absolute size-px opacity-0" />
                <LayoutPreview v-if="sample" :layout="layout.value" :company-id="sample.companyId" :settings="sample.settings" />
                <LayoutSketch v-else :layout="layout.value" />
                <span class="mt-2 block text-sm font-medium text-gray-900 dark:text-white" :class="{ 'text-center text-[13px]': !sample }">{{ layout.label }}</span>
                <span v-if="sample" class="mt-0.5 block text-sm text-muted">{{ layout.description }}</span>
            </label>
        </div>
    </Field></div>
</template>
