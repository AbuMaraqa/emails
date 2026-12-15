<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import DepartmentFields, { type DepartmentForm, type LocaleInfo } from './DepartmentFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    department: { id: number; status: number; sort_order: number; translations: Record<string, { name: string }> };
    statusOptions: Option[];
    locales: LocaleInfo[];
}>();

const form = useForm<DepartmentForm>({
    translations: props.department.translations,
    status: props.department.status,
    sort_order: props.department.sort_order,
});

function submit(): void {
    form.put(route('departments.update', props.department.id));
}
</script>

<template>
    <PageHeader :title="t('Edit Department')" :parents="[{ title: t('Departments List'), href: route('departments.index') }]" />
    <form @submit.prevent="submit">
        <DepartmentFields :form="form" :locales="locales" :status-options="statusOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('departments.index')" :submit-label="t('Update')" />
    </form>
</template>
