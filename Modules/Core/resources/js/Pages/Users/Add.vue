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
defineProps<{ roleOptions: Option[]; statusOptions: Option[]; localeOptions: Option[]; companyOptions: Option[] }>();

const form = useAppForm<UserForm>('post', route('users.store'), {
    name: '',
    email: '',
    password: '',
    status: 1,
    locale: 'ar',
    role: null,
    companies: [],
});
</script>

<template>
    <PageHeader :title="t('Add User')" :parents="[{ title: t('Users List'), href: route('users.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <UserFields :form="form" :role-options="roleOptions" :status-options="statusOptions" :locale-options="localeOptions" :company-options="companyOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('users.index')" :submit-label="t('Add User')" />
    </AppForm>
</template>
