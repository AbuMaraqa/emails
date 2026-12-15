<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import AccountFields, { type AccountForm } from './AccountFields.vue';
import { ACCOUNT_SUSPENDED } from './parts/accountStatus';
import ServerActionsCard, { type ServerActions } from './parts/ServerActionsCard.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    account: {
        id: number;
        email: string;
        local_part: string;
        domain_id: number;
        employee_id: number | null;
        type: number;
        status: number;
        quota_mb: number | null;
    };
    serverActions: ServerActions;
    domainOptions: Option[];
    employeeOptions: Option[];
    typeOptions: Option[];
    statusOptions: Option[];
    maxQuotaMb: number;
}>();

const form = useAppForm<AccountForm>('put', route('accounts.update', props.account.id), {
    local_part: props.account.local_part,
    domain_id: props.account.domain_id,
    employee_id: props.account.employee_id,
    type: props.account.type,
    status: props.account.status,
    quota_mb: props.account.quota_mb,
});
form.transform((data) => ({ ...data, quota_mb: data.quota_mb === '' ? null : data.quota_mb }));
</script>

<template>
    <PageHeader :title="t('Edit Mail Account')" :description="account.email" :parents="[{ title: t('Mail Accounts List'), href: route('accounts.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <AccountFields
            :form="form"
            :domain-options="domainOptions"
            :employee-options="employeeOptions"
            :type-options="typeOptions"
            :status-options="statusOptions"
            :max-quota-mb="maxQuotaMb"
        />
        <FormActions :processing="form.processing" :cancel-href="route('accounts.index')" :submit-label="t('Update')" />
    </AppForm>

    <div class="mt-6">
        <ServerActionsCard :account-id="account.id" :email="account.email" :suspended="account.status === ACCOUNT_SUSPENDED" :actions="serverActions" />
    </div>
</template>
