<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import FormActions from '@/Components/form/FormActions.vue';
import type { ExistingImage } from '@/Components/form/ImageUpload.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import CompanyFields, { type CompanyForm, type CompanyTranslation, type LocaleInfo } from './CompanyFields.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<{
    company: {
        id: number;
        slug: string;
        website: string | null;
        phone: string | null;
        primary_color: string;
        secondary_color: string;
        profile_approval_required: boolean;
        translations: Record<string, CompanyTranslation>;
    };
    logo: ExistingImage[];
    favicon: ExistingImage[];
    locales: LocaleInfo[];
}>();

const form = useForm<CompanyForm & { _method: 'put' }>({
    _method: 'put',
    slug: props.company.slug,
    translations: props.company.translations,
    website: props.company.website ?? '',
    phone: props.company.phone ?? '',
    primary_color: props.company.primary_color,
    secondary_color: props.company.secondary_color,
    profile_approval_required: props.company.profile_approval_required,
    logo: null,
    favicon: null,
    remove_logo: false,
    remove_favicon: false,
});

const removedLogo = ref<(number | string)[]>([]);
const removedFavicon = ref<(number | string)[]>([]);

watch(removedLogo, (ids) => (form.remove_logo = ids.length > 0));
watch(removedFavicon, (ids) => (form.remove_favicon = ids.length > 0));

// The files go as multipart: PUT is sent as POST with `_method`.
function submit(): void {
    form.post(route('companies.update', props.company.id), { forceFormData: true });
}
</script>

<template>
    <PageHeader :title="t('Edit Company')" :parents="[{ title: t('Companies List'), href: route('companies.index') }]" />
    <form @submit.prevent="submit">
        <CompanyFields v-model:removed-logo="removedLogo" v-model:removed-favicon="removedFavicon" :form="form" :locales="locales" :logo="logo" :favicon="favicon" />
        <FormActions :processing="form.processing" :cancel-href="route('companies.index')" :submit-label="t('Update')" />
    </form>
</template>
