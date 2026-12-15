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
import DepartmentFields, { type DepartmentForm, type LocaleInfo } from './DepartmentFields.vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ statusOptions: Option[]; locales: LocaleInfo[] }>();

const company = openedCompany();
const form = useForm<DepartmentForm>({
    translations: Object.fromEntries(props.locales.map((locale): [string, { name: string }] => [locale.code, { name: '' }])),
    status: 1,
    sort_order: 0,
});

/** The server's "choose a company first" arrives on `company`, a key the form does not have. */
const companyError = computed(() => (form.errors as Record<string, string | undefined>).company);

function submit(): void {
    form.transform((data) => ({ ...data, company_id: company?.id ?? null })).post(route('departments.store'));
}
</script>

<template>
    <PageHeader :title="t('Add Department')" :parents="[{ title: t('Departments List'), href: route('departments.index') }]" />
    <CompanyNotice :error="companyError" />
    <form @submit.prevent="submit">
        <DepartmentFields :form="form" :locales="locales" :status-options="statusOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('departments.index')" :submit-label="t('Add Department')" />
    </form>
</template>
