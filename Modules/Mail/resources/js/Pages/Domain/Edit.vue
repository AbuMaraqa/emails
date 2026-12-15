<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import DomainFields, { type DomainForm } from './DomainFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    domain: { id: number; name: string; company_id: number; dkim_selector: string | null; active: boolean };
    companyOptions: Option[];
}>();

const form = useForm<DomainForm>({
    name: props.domain.name,
    company_id: props.domain.company_id,
    dkim_selector: props.domain.dkim_selector ?? '',
    active: props.domain.active,
});

function submit(): void {
    form.put(route('domains.update', props.domain.id));
}
</script>

<template>
    <PageHeader :title="t('Edit Domain')" :parents="[{ title: t('Domains List'), href: route('domains.index') }]" />
    <form @submit.prevent="submit">
        <DomainFields :form="form" :company-options="companyOptions" />
        <FormActions :processing="form.processing" :cancel-href="route('domains.index')" :submit-label="t('Update')" />
    </form>
</template>
