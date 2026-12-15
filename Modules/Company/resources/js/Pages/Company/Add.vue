<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import CompanyFields, { type CompanyForm, type CompanyTranslation, type LocaleInfo } from './CompanyFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ statusOptions: Option[]; locales: LocaleInfo[] }>();

const form = useForm<CompanyForm>({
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
    form.post(route('companies.store'), { forceFormData: true });
}
</script>

<template>
    <PageHeader :title="t('Add Company')" :parents="[{ title: t('Companies List'), href: route('companies.index') }]" />
    <form @submit.prevent="submit">
        <CompanyFields :form="form" :locales="locales" :status-options="statusOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('companies.index')" :submit-label="t('Add Company')" />
    </form>
</template>
