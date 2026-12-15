<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import CompanyNotice from '../parts/CompanyNotice.vue';
import EmployeeFields, { type EmployeeForm, type EmployeeTranslation, type LocaleInfo } from './EmployeeFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ departmentOptions: Option[]; statusOptions: Option[]; platformOptions: Option[]; locales: LocaleInfo[]; photoLimits: FileLimits }>();

const company = openedCompany();
const form = useAppForm<EmployeeForm>('post', route('employees.store'), {
    translations: Object.fromEntries(
        props.locales.map((locale): [string, EmployeeTranslation] => [locale.code, { first_name: '', last_name: '', job_title: '', work_location: '' }]),
    ),
    department_id: null,
    employee_number: '',
    work_phone: '',
    mobile_phone: '',
    extension: '',
    website: '',
    status: 1,
    social_links: [],
    photo: null,
    remove_photo: false,
});
form.transform((data) => ({ ...data, company_id: company?.id ?? null }));
</script>

<template>
    <PageHeader :title="t('Add Employee')" :parents="[{ title: t('Employees List'), href: route('employees.index') }]" />
    <CompanyNotice />
    <AppForm :form="form" @submit="form.submit({ forceFormData: true })">
        <EmployeeFields :form="form" :locales="locales" :photo-limits="photoLimits" :department-options="departmentOptions" :status-options="statusOptions" :platform-options="platformOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('employees.index')" :submit-label="t('Add Employee')" />
    </AppForm>
</template>
