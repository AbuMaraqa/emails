<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import CompanyFields, { type CompanyForm, type CompanyTranslation, type LocaleInfo } from './CompanyFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ statusOptions: Option[]; locales: LocaleInfo[]; imageLimits: FileLimits }>();

const form = useAppForm<CompanyForm>('post', route('companies.store'), {
    slug: '',
    translations: Object.fromEntries(
        props.locales.map((locale): [string, CompanyTranslation] => [locale.code, { name: '', legal_name: '', address: '', description: '' }]),
    ),
    website: '',
    phone: '',
    primary_color: '#1B2A5E',
    secondary_color: '#A88433',
    profile_approval_required: true,
    status: 1,
    logo: null,
    favicon: null,
    remove_logo: false,
    remove_favicon: false,
});

function submit(): void {
    form.submit({ forceFormData: true });
}
</script>

<template>
    <PageHeader :title="t('Add Company')" :parents="[{ title: t('Companies List'), href: route('companies.index') }]" />
    <AppForm :form="form" @submit="submit">
        <CompanyFields :form="form" :locales="locales" :image-limits="imageLimits" :status-options="statusOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('companies.index')" :submit-label="t('Add Company')" />
    </AppForm>
</template>
