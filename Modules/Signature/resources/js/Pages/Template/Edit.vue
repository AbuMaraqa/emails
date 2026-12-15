<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { confirm } from '@/lib/confirm';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import type { TemplateAssignments, TemplateDetails, TemplateForm, TemplateFormOptions, TemplateVersionRow } from './parts/types';
import TemplateFields from './TemplateFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<
    TemplateFormOptions & {
        template: TemplateDetails;
        versions: TemplateVersionRow[];
        can: { update: boolean; publish: boolean; assign: boolean; duplicate: boolean; delete: boolean };
        affectedAccounts: number;
        company: { id: number; name: string } | null;
        assignments: TemplateAssignments | null;
        departmentOptions: Option[];
        domainOptions: Option[];
        employeeOptions: Option[];
    }
>();

const form = useAppForm<TemplateForm>('put', route('templates.update', props.template.id), {
    name: props.template.name,
    layout: props.template.layout,
    is_locked: props.template.is_locked,
    settings: props.template.settings,
});

async function publish(): Promise<void> {
    if (await confirm({ title: t('Publish :name?', { name: props.template.name }), description: t('Accounts whose signature changes: :count', { count: props.affectedAccounts }), confirmLabel: t('Publish'), tone: 'primary' })) {
        router.post(route('templates.publish', props.template.id), {}, { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="template.name" :parents="[{ title: t('Signature Templates List'), href: route('templates.index') }]">
        <template #actions>
            <Badge :tone="template.has_unpublished_changes ? 'warning' : 'success'" dot>{{ template.has_unpublished_changes ? t('Unpublished changes') : template.status_label }}</Badge>
            <Button v-if="can.publish" @click="publish">{{ t('Publish') }}</Button>
        </template>
    </PageHeader>

    <p v-if="!can.update" class="rounded-xl border border-line bg-card px-4 py-3 text-sm text-muted">{{ t('You can use this template or copy it. Only a Super Admin changes it.') }}</p>
    <AppForm v-else :form="form" @submit="form.submit({ preserveScroll: true })">
        <TemplateFields :form="form" :options="props" />
        <FormActions :processing="form.processing" :cancel-href="route('templates.index')" :submit-label="t('Save draft')" />
    </AppForm>
</template>
