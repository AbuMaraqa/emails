<script setup lang="ts">
import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import type { NewTemplateForm, TemplateFormOptions, TemplateSettings } from './parts/types';
import TemplateFields from './TemplateFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<
    TemplateFormOptions & {
        defaults: TemplateSettings;
        companyOptions: (Option & { has_template: boolean })[];
        companyId: number | null;
        canShare: boolean;
        canAssign: boolean;
    }
>();

const form = useAppForm<NewTemplateForm>('post', route('templates.store'), {
    name: '',
    layout: props.layouts[0].value,
    is_locked: false,
    settings: props.defaults,
    shared: false,
    company_id: props.companyId,
    assign_to_company: props.canAssign,
});
</script>

<template>
    <PageHeader :title="t('Add Signature Template')" :parents="[{ title: t('Signature Templates List'), href: route('templates.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <TemplateFields :form="form" :options="props">
            <Toggle v-if="canShare" v-model="form.shared" name="shared" :label="t('For every company')" :hint="t('Every company may use it. Only a Super Admin changes it.')" />
            <SelectInput v-if="!form.shared" v-model="form.company_id" name="company_id" :label="t('Company')" :options="companyOptions" required />
            <Toggle
                v-if="canAssign && !form.shared"
                v-model="form.assign_to_company"
                name="assign_to_company"
                :label="t('Use it for the whole company')"
                :hint="t('It starts working when you publish it. A company that has a published template keeps it.')"
            />
        </TemplateFields>
        <FormActions :processing="form.processing" :cancel-href="route('templates.index')" :submit-label="t('Add Signature Template')" />
    </AppForm>
</template>
