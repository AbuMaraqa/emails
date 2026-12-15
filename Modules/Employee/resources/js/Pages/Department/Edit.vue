<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import DepartmentFields, { type DepartmentForm, type LocaleInfo } from './DepartmentFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    department: { id: number; status: number; sort_order: number; translations: Record<string, { name: string }> };
    statusOptions: Option[];
    locales: LocaleInfo[];
}>();

const form = useAppForm<DepartmentForm>('put', route('departments.update', props.department.id), {
    translations: props.department.translations,
    status: props.department.status,
    sort_order: props.department.sort_order,
});
</script>

<template>
    <PageHeader :title="t('Edit Department')" :parents="[{ title: t('Departments List'), href: route('departments.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <DepartmentFields :form="form" :locales="locales" :status-options="statusOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('departments.index')" :submit-label="t('Update')" />
    </AppForm>
</template>
