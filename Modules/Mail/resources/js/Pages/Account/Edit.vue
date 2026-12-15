<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import Card from '@/Components/ui/Card.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import SignatureCard from '@modules/Signature/resources/js/Pages/Signature/parts/SignatureCard.vue';
import type { AccountSignature } from '@modules/Signature/resources/js/Pages/Signature/parts/types';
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
        signature_locales: string[];
        default_signature_locale: string;
    };
    /** Null for someone who may not see signatures. */
    signatures: AccountSignature[] | null;
    serverActions: ServerActions;
    domainOptions: Option[];
    employeeOptions: Option[];
    typeOptions: Option[];
    statusOptions: Option[];
    maxQuotaMb: number;
    locales: { code: string; native: string }[];
}>();

const form = useAppForm<AccountForm>('put', route('accounts.update', props.account.id), {
    local_part: props.account.local_part,
    domain_id: props.account.domain_id,
    employee_id: props.account.employee_id,
    type: props.account.type,
    status: props.account.status,
    quota_mb: props.account.quota_mb,
    signature_locales: props.account.signature_locales,
    default_signature_locale: props.account.default_signature_locale,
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
            :locales="locales"
        />
        <FormActions :processing="form.processing" :cancel-href="route('accounts.index')" :submit-label="t('Update')" />
    </AppForm>

    <div class="mt-6 grid gap-6">
        <Card v-if="signatures" :title="t('The signature')"><SignatureCard :accounts="signatures" /></Card>
        <ServerActionsCard :account-id="account.id" :email="account.email" :suspended="account.status === ACCOUNT_SUSPENDED" :actions="serverActions" />
    </div>
</template>
