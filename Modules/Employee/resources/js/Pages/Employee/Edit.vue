<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import FormActions from '@/Components/form/FormActions.vue';
import type { ExistingImage } from '@/Components/form/ImageUpload.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import EmployeeFields, { type EmployeeForm, type EmployeeTranslation, type LocaleInfo, type SocialLinkForm } from './EmployeeFields.vue';
import EmployeeAccountsCard from './parts/EmployeeAccountsCard.vue';
import InviteCard from './parts/InviteCard.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    employee: {
        id: number;
        name: string;
        department_id: number | null;
        employee_number: string | null;
        work_phone: string | null;
        mobile_phone: string | null;
        extension: string | null;
        website: string | null;
        status: number;
        translations: Record<string, EmployeeTranslation>;
        social_links: SocialLinkForm[];
    };
    photo: ExistingImage[];
    account: { email: string } | null;
    defaultInviteEmail: string | null;
    accounts: { id: number; email: string; type_label: string; status: number; status_label: string }[];
    departmentOptions: Option[];
    statusOptions: Option[];
    platformOptions: Option[];
    locales: LocaleInfo[];
}>();

const form = useForm<EmployeeForm & { _method: 'put' }>({
    _method: 'put',
    translations: props.employee.translations,
    department_id: props.employee.department_id,
    employee_number: props.employee.employee_number ?? '',
    work_phone: props.employee.work_phone ?? '',
    mobile_phone: props.employee.mobile_phone ?? '',
    extension: props.employee.extension ?? '',
    website: props.employee.website ?? '',
    status: props.employee.status,
    social_links: props.employee.social_links,
    photo: null,
    remove_photo: false,
});

const removedPhoto = ref<(number | string)[]>([]);
watch(removedPhoto, (ids) => (form.remove_photo = ids.length > 0));

// The photo goes as multipart: PUT is sent as POST with `_method`.
function submit(): void {
    form.post(route('employees.update', props.employee.id), { forceFormData: true });
}
</script>

<template>
    <PageHeader :title="t('Edit Employee')" :description="employee.name" :parents="[{ title: t('Employees List'), href: route('employees.index') }]" />
    <form @submit.prevent="submit">
        <EmployeeFields
            v-model:removed-photo="removedPhoto"
            :form="form"
            :locales="locales"
            :photo="photo"
            :department-options="departmentOptions"
            :status-options="statusOptions"
            :platform-options="platformOptions"
        />
        <FormActions :processing="form.processing" :cancel-href="route('employees.index')" :submit-label="t('Update')" />
    </form>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
        <EmployeeAccountsCard :accounts="accounts" />
        <InviteCard :employee-id="employee.id" :account="account" :default-email="defaultInviteEmail" />
    </div>
</template>
