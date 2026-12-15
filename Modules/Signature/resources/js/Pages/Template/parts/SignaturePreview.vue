<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { controlClasses } from '@/Components/form/controlClasses';
import type { Option } from '@/Components/form/SelectInput.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import ChoiceButtons from '@/Components/ui/ChoiceButtons.vue';
import { t } from '@/lib/i18n';
import { CircleAlert, Info } from '@/lib/icons';
import { route } from '@/lib/route';
import { useLocales } from '@/lib/useLocales';

import SignatureFrame from '../../parts/SignatureFrame.vue';
import type { LocaleInfo, TemplateSettings } from './types';
import { useSignaturePreview } from './useSignaturePreview';

/**
 * The signature as it will be, beside the settings: for one employee or the example, in each
 * language, at the width of a computer or a phone, on white or on dark. `current` tells the page
 * whether it shows what is on the screen now.
 */
const props = defineProps<{
    templateId: number;
    layout: string;
    settings: TemplateSettings;
    companyId: number | null;
    employeeOptions: Option[];
    locales: LocaleInfo[];
}>();

const current = defineModel<boolean>('current', { default: false });

const { current: pageLocale } = useLocales();
const employeeId = ref<number | null>(props.employeeOptions.length ? Number(props.employeeOptions[0].value) : null);
const locale = ref(pageLocale.value?.code ?? props.locales[0].code);
const screen = ref('computer');
const background = ref('white');

const dir = computed(() => props.locales.find((item) => item.code === locale.value)?.dir ?? 'rtl');

const { html, example, loading, failed, isCurrent, retry } = useSignaturePreview(
    () => route('templates.preview', props.templateId),
    () => ({ locale: locale.value, layout: props.layout, settings: props.settings, company_id: props.companyId, employee_id: employeeId.value }),
);
watch(isCurrent, (value) => (current.value = value), { immediate: true, flush: 'sync' });
</script>

<template>
    <Card :title="t('This is how it looks')">
        <template v-if="employeeOptions.length" #actions>
            <select v-model="employeeId" :aria-label="t('Show the signature of')" :class="[controlClasses, 'h-9 max-w-56 pe-8']">
                <option v-for="employee in employeeOptions" :key="employee.value" :value="employee.value">{{ employee.label }}</option>
                <option :value="null">{{ t('An example') }}</option>
            </select>
        </template>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <ChoiceButtons v-model="locale" :label="t('Language')" :options="locales.map((item) => ({ value: item.code, label: item.native }))" />
            <!-- On a phone it is the phone's width already. -->
            <ChoiceButtons v-model="screen" class="max-sm:hidden" :label="t('Screen')" :options="[{ value: 'computer', label: t('Computer') }, { value: 'phone', label: t('Phone screen') }]" />
            <ChoiceButtons v-model="background" :label="t('Background')" :options="[{ value: 'white', label: t('White') }, { value: 'dark', label: t('Dark') }]" />
        </div>

        <div v-if="failed" role="alert" class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
            <CircleAlert class="size-4.5 shrink-0" />
            <span class="flex-1">{{ t('The signature could not be drawn. Check your connection, then try again.') }}</span>
            <Button size="sm" @click="retry">{{ t('Try again') }}</Button>
        </div>

        <div class="overflow-hidden rounded-lg border border-line transition-opacity" :class="[screen === 'phone' ? 'mx-auto max-w-[360px]' : '', { 'opacity-60': loading }]" :aria-busy="loading">
            <SignatureFrame v-if="html" :html="html" :dir="dir" :dark="background === 'dark'" :min-height="160" />
            <div v-else class="h-56 animate-pulse bg-gray-100 dark:bg-white/5" />
        </div>

        <p v-if="example" class="mt-3 flex items-start gap-2 text-sm text-muted">
            <Info class="mt-0.5 size-4 shrink-0" />
            {{ employeeOptions.length ? t('This is an example, not a real employee.') : t('This is an example, not a real employee. Each employee gets the same signature with their own details.') }}
        </p>
        <p v-if="background === 'dark'" class="mt-3 flex items-start gap-2 text-sm text-muted"><Info class="mt-0.5 size-4 shrink-0" />{{ t('On a dark background most mail programs lighten the text by themselves. Here you see it before that.') }}</p>
    </Card>
</template>
