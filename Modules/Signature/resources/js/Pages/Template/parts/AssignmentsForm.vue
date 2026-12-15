<script setup lang="ts">
import { ref } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import MultiSelect from '@/Components/form/MultiSelect.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Fold from '@/Components/ui/Fold.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import type { TemplateAssignments } from './types';

/** Who uses the signature: the whole company, or only some of it. Saved by itself. */
const props = defineProps<{
    templateId: number;
    company: { id: number; name: string };
    assignments: TemplateAssignments;
    departmentOptions: Option[];
    domainOptions: Option[];
    employeeOptions: Option[];
}>();

const form = useAppForm<TemplateAssignments>('put', route('templates.assign', props.templateId), { ...props.assignments });
form.transform((data) => ({ ...data, company_id: props.company.id }));

const someOnly = ref(props.assignments.departments.length + props.assignments.domains.length + props.assignments.employees.length > 0);
</script>

<template>
    <Card :title="t('Who uses it')">
        <AppForm :form="form" class="grid gap-4" @submit="form.submit({ preserveScroll: true })">
            <Toggle v-model="form.company" name="company" :label="t('Everyone in :company', { company: company.name })" :hint="t('New employees get it by themselves.')" />
            <div class="border-t border-line pt-4">
                <Fold v-model:open="someOnly" :title="t('Only some of the company')" :description="t('The signature given to an employee comes before their department\'s, and the department\'s before the company\'s.')">
                    <div class="grid gap-4">
                        <MultiSelect v-model="form.departments" name="departments" :label="t('Departments')" :options="departmentOptions" />
                        <MultiSelect v-model="form.employees" name="employees" :label="t('Employees')" :options="employeeOptions" />
                        <MultiSelect v-model="form.domains" name="domains" :label="t('Domains')" :options="domainOptions" />
                    </div>
                </Fold>
            </div>
            <div><Button type="submit" :loading="form.processing" :disabled="!form.isDirty">{{ t('Save') }}</Button></div>
        </AppForm>
    </Card>
</template>
