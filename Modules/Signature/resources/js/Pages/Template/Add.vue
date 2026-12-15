<script setup lang="ts">
import { computed, watch } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Card from '@/Components/ui/Card.vue';
import Fold from '@/Components/ui/Fold.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { Info } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import LayoutPicker from './parts/LayoutPicker.vue';
import type { NewTemplateForm, TemplateFormOptions, TemplateSettings } from './parts/types';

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

const nameFor = (companyId: number | null): string => {
    const company = props.companyOptions.find((option) => option.value === companyId);

    return company ? t('Signature of :company', { company: company.label }) : t('A signature for every company');
};

const form = useAppForm<NewTemplateForm>('post', route('templates.store'), {
    name: nameFor(props.companyId),
    layout: props.layouts[0].value,
    is_locked: false,
    settings: props.defaults,
    shared: false,
    company_id: props.companyId,
    assign_to_company: props.canAssign,
});

/** Inside one company there is nothing to choose: the signature is for that company. */
const current = openedCompany();
const company = computed(() => (form.shared ? undefined : props.companyOptions.find((option) => option.value === form.company_id)));

// The ready name follows the company until another one is typed.
watch(
    () => (form.shared ? null : form.company_id),
    (id, was) => {
        if (form.name === nameFor(was)) form.name = nameFor(id);
    },
);
</script>

<template>
    <PageHeader :title="t('Create a signature')" :description="t('Choose the look you like. You can change everything on the next page before it is published.')" :parents="[{ title: t('Signature Templates List'), href: route('templates.index') }]" />
    <AppForm :form="form" @submit="form.submit()">
        <Card>
            <div class="grid gap-6">
                <SelectInput v-if="current === null && !form.shared" v-model="form.company_id" name="company_id" class="max-w-md" :label="t('Company')" :options="companyOptions" :placeholder="t('Choose a company')" required />
                <LayoutPicker v-model="form.layout" :layouts="layouts" :sample="{ companyId: form.shared ? null : form.company_id, settings: form.settings }" />
                <p v-if="company?.has_template" class="flex items-start gap-2 text-sm text-muted">
                    <Info class="mt-0.5 size-4 shrink-0" />{{ t('This company already has a published signature. It stays until you give this one to the company on the next page.') }}
                </p>
            </div>
        </Card>

        <Card>
            <Fold :title="t('More options')">
                <div class="grid gap-4">
                    <TextInput v-model="form.name" name="name" class="max-w-md" :label="t('Name in your list')" :hint="t('Only you see it. It does not show in the signature.')" required :maxlength="255" />
                    <Toggle v-if="canShare" v-model="form.shared" name="shared" :label="t('For every company')" :hint="t('Every company may use it, with its own logo and colors. Only a Super Admin changes it.')" />
                    <Toggle v-if="canAssign && !form.shared" v-model="form.assign_to_company" name="assign_to_company" :label="t('Use it for the whole company')" :hint="t('Every employee gets it when you publish it.')" />
                </div>
            </Fold>
        </Card>
        <FormActions :processing="form.processing" :cancel-href="route('templates.index')" :submit-label="t('Continue')" />
    </AppForm>
</template>
