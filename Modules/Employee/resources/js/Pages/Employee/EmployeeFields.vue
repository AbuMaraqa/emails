<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import ImageUpload, { type ExistingImage } from '@/Components/form/ImageUpload.vue';
import Repeater from '@/Components/form/Repeater.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';

export interface EmployeeTranslation {
    first_name: string;
    last_name: string;
    job_title: string;
    work_location: string;
}

export interface SocialLinkForm {
    platform: number | null;
    url: string;
}

export interface EmployeeForm {
    translations: Record<string, EmployeeTranslation>;
    department_id: number | null;
    employee_number: string;
    work_phone: string;
    mobile_phone: string;
    extension: string;
    website: string;
    status: number;
    social_links: SocialLinkForm[];
    photo: File | null;
    remove_photo: boolean;
}

export interface LocaleInfo {
    code: string;
    native: string;
    dir: 'rtl' | 'ltr';
}

const props = defineProps<{
    form: InertiaForm<EmployeeForm>;
    locales: LocaleInfo[];
    departmentOptions: Option[];
    statusOptions: Option[];
    platformOptions: Option[];
    photo?: ExistingImage[];
    photoLimits: FileLimits;
}>();

/** In a variable: vue-tsc misreads https:// inside a slot as a comment. */
const linkPlaceholder = 'https://';

const removedPhoto = defineModel<(number | string)[]>('removedPhoto', { default: () => [] });

const errors = computed(() => props.form.errors as Record<string, string | undefined>);

const tabs = computed(() =>
    props.locales.map((locale) => ({
        value: locale.code,
        label: locale.native,
        hasError: Object.keys(errors.value).some((key) => key.startsWith(`translations.${locale.code}.`)),
    })),
);
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-3">
        <div class="grid gap-4 lg:col-span-2">
            <Card :title="t('Employee Information')">
                <Tabs :tabs="tabs">
                    <template v-for="locale in locales" :key="locale.code" #[locale.code]>
                        <div class="grid gap-4 md:grid-cols-2" :dir="locale.dir">
                            <TextInput v-model="form.translations[locale.code].first_name" :name="`translations.${locale.code}.first_name`" :label="t('First name')" required :maxlength="255" />
                            <TextInput v-model="form.translations[locale.code].last_name" :name="`translations.${locale.code}.last_name`" :label="t('Last name')" required :maxlength="255" />
                            <TextInput v-model="form.translations[locale.code].job_title" :name="`translations.${locale.code}.job_title`" :label="t('Job title')" :maxlength="255" />
                            <TextInput v-model="form.translations[locale.code].work_location" :name="`translations.${locale.code}.work_location`" :label="t('Work location')" :maxlength="255" />
                        </div>
                    </template>
                </Tabs>
            </Card>

            <Card :title="t('Contact')">
                <div class="grid gap-4 md:grid-cols-2">
                    <TextInput v-model="form.work_phone" name="work_phone" :label="t('Work phone')" type="tel" dir="ltr" :maxlength="20" />
                    <TextInput v-model="form.mobile_phone" name="mobile_phone" :label="t('Mobile phone')" type="tel" dir="ltr" :maxlength="20" />
                    <TextInput v-model="form.extension" name="extension" :label="t('Extension')" dir="ltr" :maxlength="10" />
                    <TextInput v-model="form.website" name="website" :label="t('Website')" type="url" dir="ltr" placeholder="https://" :maxlength="255" />
                </div>
            </Card>

            <Card :title="t('Links')" :description="t('Full links that start with https://.')">
                <Repeater v-model="form.social_links" name="social_links" :item-label="(_, index) => t('Link :number', { number: index + 1 })" :new-item="() => ({ platform: 1, url: '' })" :add-label="t('Add link')" :empty-text="t('No links yet.')" :max="10">
                    <template #item="{ item, field }">
                        <div class="grid gap-4 md:grid-cols-3">
                            <SelectInput v-model="item.platform" :name="field('platform')" :label="t('Platform')" :options="platformOptions" required />
                            <TextInput v-model="item.url" :name="field('url')" class="md:col-span-2" :label="t('Link')" type="url" dir="ltr" :placeholder="linkPlaceholder" required :maxlength="2048" />
                        </div>
                    </template>
                </Repeater>
            </Card>
        </div>

        <div class="grid gap-4">
            <Card :title="t('Photo')">
                <ImageUpload
                    v-model="form.photo"
                    name="photo"
                    v-model:removed="removedPhoto"
                    :hint="t('A clear face photo, PNG, JPEG or WebP, up to 5 MB and at least 200 × 200 pixels. The middle square is used.')"
                    accept="image/jpeg,image/png,image/webp"
                    :limits="photoLimits"
                    :existing="photo"
                />
            </Card>

            <Card :title="t('Work')">
                <div class="grid gap-4">
                    <TextInput v-model="form.employee_number" name="employee_number" :label="t('Employee number')" dir="ltr" :maxlength="50" />
                    <SelectInput v-model="form.department_id" name="department_id" :label="t('Department')" :options="departmentOptions" :placeholder="t('No department')" />
                    <SelectInput v-model="form.status" name="status" :label="t('Status')" :options="statusOptions" required />
                </div>
            </Card>
        </div>
    </div>
</template>
