<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { can, t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import GeneralTab from './parts/GeneralTab.vue';
import type { SettingsForm } from './parts/types';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    settings: { site_name: string; panel_color: string; default_locale: string };
    colorPresets: string[];
    localeOptions: Option[];
}>();

const form = useAppForm<SettingsForm>('put', route('settings.update'), { ...props.settings });

function submit(): void {
    form.submit({ preserveScroll: true });
}
</script>

<template>
    <PageHeader :title="t('Settings')" />
    <AppForm :form="form" @submit="submit">
        <GeneralTab :form="form" :color-presets="colorPresets" :locale-options="localeOptions" />
        <FormActions v-if="can('Setting Update')" :processing="form.processing" />
    </AppForm>
</template>
