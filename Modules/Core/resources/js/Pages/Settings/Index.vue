<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { can, t } from '@/lib/i18n';
import { route } from '@/lib/route';

import GeneralTab from './parts/GeneralTab.vue';
import type { SettingsForm } from './parts/types';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    settings: { site_name: string; panel_color: string; default_locale: string };
    colorPresets: string[];
    localeOptions: Option[];
}>();

const form = useForm<SettingsForm>({ ...props.settings });

function submit(): void {
    form.put(route('settings.update'), { preserveScroll: true });
}
</script>

<template>
    <PageHeader :title="t('Settings')" />
    <form @submit.prevent="submit">
        <GeneralTab :form="form" :color-presets="colorPresets" :locale-options="localeOptions" />
        <FormActions v-if="can('Setting Update')" :processing="form.processing" />
    </form>
</template>
