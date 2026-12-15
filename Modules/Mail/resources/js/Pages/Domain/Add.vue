<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import DomainFields, { type DomainForm } from './DomainFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ companyOptions: Option[]; currentCompanyId: number | null }>();

const form = useAppForm<DomainForm>('post', route('domains.store'), {
    name: '',
    company_id: props.currentCompanyId,
    dkim_selector: '',
    active: true,
});
</script>

<template>
    <PageHeader :title="t('Add Domain')" :parents="[{ title: t('Domains List'), href: route('domains.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <DomainFields :form="form" :company-options="companyOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('domains.index')" :submit-label="t('Add Domain')" />
    </AppForm>
</template>
