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

import CompanyNotice from '../parts/CompanyNotice.vue';
import EmployeeFields, { type EmployeeForm, type EmployeeTranslation, type LocaleInfo } from './EmployeeFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ departmentOptions: Option[]; statusOptions: Option[]; platformOptions: Option[]; locales: LocaleInfo[] }>();

const company = openedCompany();
const form = useForm<EmployeeForm>({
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

/** The server's "choose a company first" arrives on `company`, a key the form does not have. */
const companyError = computed(() => (form.errors as Record<string, string | undefined>).company);

function submit(): void {
    form.transform((data) => ({ ...data, company_id: company?.id ?? null })).post(route('employees.store'), { forceFormData: true });
}
</script>

<template>
    <PageHeader :title="t('Add Employee')" :parents="[{ title: t('Employees List'), href: route('employees.index') }]" />
    <CompanyNotice :error="companyError" />
    <form @submit.prevent="submit">
        <EmployeeFields :form="form" :locales="locales" :department-options="departmentOptions" :status-options="statusOptions" :platform-options="platformOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('employees.index')" :submit-label="t('Add Employee')" />
    </form>
</template>
