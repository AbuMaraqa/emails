<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import UserFields, { type UserForm } from './UserFields.vue';

defineOptions({ layout: AdminLayout });

/** The password is changed from the users list ("Reset password"), not on this form. */
const props = defineProps<{
    user: Omit<UserForm, 'password'> & { id: number; can_manage_account: boolean };
    roleOptions: Option[];
    statusOptions: Option[];
    localeOptions: Option[];
    companyOptions: Option[];
}>();

const { id, can_manage_account: canManageAccount, ...values } = props.user;
const form = useAppForm<UserForm>('put', route('users.update', id), { ...values });
</script>

<template>
    <PageHeader :title="t('Edit User')" :parents="[{ title: t('Users List'), href: route('users.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <UserFields :form="form" :role-options="roleOptions" :status-options="statusOptions" :locale-options="localeOptions" :company-options="companyOptions" editing :locked="!canManageAccount" />
        <FormActions :processing="form.processing" :cancel-href="route('users.index')" :submit-label="t('Update')" />
    </AppForm>
</template>
