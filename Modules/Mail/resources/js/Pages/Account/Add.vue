<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import CompanyNotice from '@modules/Employee/resources/js/Pages/parts/CompanyNotice.vue';
import AccountFields, { type AccountForm } from './AccountFields.vue';
import { ACCOUNT_ACTIVE } from './parts/accountStatus';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    domainOptions: Option[];
    employeeOptions: Option[];
    typeOptions: Option[];
    statusOptions: Option[];
    maxQuotaMb: number;
    locales: { code: string; native: string }[];
}>();

const company = openedCompany();
const form = useAppForm<AccountForm>('post', route('accounts.store'), {
    local_part: '',
    domain_id: props.domainOptions.length === 1 ? Number(props.domainOptions[0].value) : null,
    employee_id: null,
    type: Number(props.typeOptions[0]?.value ?? 1),
    status: ACCOUNT_ACTIVE,
    quota_mb: null,
    signature_locales: ['ar'],
    default_signature_locale: 'ar',
});
form.transform((data) => ({ ...data, company_id: company?.id ?? null, quota_mb: data.quota_mb === '' ? null : data.quota_mb }));
</script>

<template>
    <PageHeader :title="t('Add Mail Account')" :parents="[{ title: t('Mail Accounts List'), href: route('accounts.index') }]" />
    <CompanyNotice />
    <AppForm :form="form" @submit="form.submit()">
        <AccountFields
            :form="form"
            :domain-options="domainOptions"
            :employee-options="employeeOptions"
            :type-options="typeOptions"
            :status-options="statusOptions"
            :max-quota-mb="maxQuotaMb"
            :locales="locales"
        />
        <FormActions :processing="form.processing" :cancel-href="route('accounts.index')" :submit-label="t('Add Mail Account')" />
    </AppForm>
</template>
