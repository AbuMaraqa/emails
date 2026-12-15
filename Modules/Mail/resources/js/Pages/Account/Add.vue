<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';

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
}>();

const company = openedCompany();
const form = useForm<AccountForm>({
    local_part: '',
    domain_id: props.domainOptions.length === 1 ? Number(props.domainOptions[0].value) : null,
    employee_id: null,
    type: Number(props.typeOptions[0]?.value ?? 1),
    status: ACCOUNT_ACTIVE,
    quota_mb: null,
});

const companyError = computed(() => (form.errors as Record<string, string | undefined>).company);

function submit(): void {
    form.transform((data) => ({ ...data, company_id: company?.id ?? null, quota_mb: data.quota_mb === '' ? null : data.quota_mb })).post(route('accounts.store'));
}
</script>

<template>
    <PageHeader :title="t('Add Mail Account')" :parents="[{ title: t('Mail Accounts List'), href: route('accounts.index') }]" />
    <CompanyNotice :error="companyError" />
    <form @submit.prevent="submit">
        <AccountFields
            :form="form"
            :domain-options="domainOptions"
            :employee-options="employeeOptions"
            :type-options="typeOptions"
            :status-options="statusOptions"
            :max-quota-mb="maxQuotaMb"
        />
        <FormActions :processing="form.processing" :cancel-href="route('accounts.index')" :submit-label="t('Add Mail Account')" />
    </form>
</template>
