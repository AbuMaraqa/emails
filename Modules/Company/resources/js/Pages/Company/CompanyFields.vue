<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import ColorInput from '@/Components/form/ColorInput.vue';
import ImageUpload, { type ExistingImage } from '@/Components/form/ImageUpload.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextareaInput from '@/Components/form/TextareaInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Card from '@/Components/ui/Card.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';

export interface CompanyTranslation {
    name: string;
    legal_name: string;
    address: string;
    description: string;
}

export interface CompanyForm {
    slug: string;
    translations: Record<string, CompanyTranslation>;
    website: string;
    phone: string;
    primary_color: string;
    secondary_color: string;
    profile_approval_required: boolean;
    /** Chosen on a new company only; afterwards from the list (activate, deactivate, archive). */
    status?: number;
    logo: File | null;
    favicon: File | null;
    remove_logo: boolean;
    remove_favicon: boolean;
}

export interface LocaleInfo {
    code: string;
    native: string;
    dir: 'rtl' | 'ltr';
}

const props = defineProps<{
    form: InertiaForm<CompanyForm>;
    locales: LocaleInfo[];
    statusOptions?: Option[];
    logo?: ExistingImage[];
    favicon?: ExistingImage[];
    imageLimits: FileLimits;
}>();

const removedLogo = defineModel<(number | string)[]>('removedLogo', { default: () => [] });
const removedFavicon = defineModel<(number | string)[]>('removedFavicon', { default: () => [] });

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
            <Card :title="t('Company Information')">
                <Tabs :tabs="tabs">
                    <template v-for="locale in locales" :key="locale.code" #[locale.code]>
                        <div class="grid gap-4 md:grid-cols-2" :dir="locale.dir">
                            <TextInput v-model="form.translations[locale.code].name" :name="`translations.${locale.code}.name`" :label="t('Name')" required :maxlength="255" />
                            <TextInput v-model="form.translations[locale.code].legal_name" :name="`translations.${locale.code}.legal_name`" :label="t('Legal name')" :maxlength="255" />
                            <TextInput v-model="form.translations[locale.code].address" :name="`translations.${locale.code}.address`" class="md:col-span-2" :label="t('Address')" :maxlength="255" />
                            <TextareaInput v-model="form.translations[locale.code].description" :name="`translations.${locale.code}.description`" class="md:col-span-2" :label="t('Description')" :maxlength="5000" />
                        </div>
                    </template>
                </Tabs>
            </Card>

            <Card :title="t('Contact')">
                <div class="grid gap-4 md:grid-cols-2">
                    <TextInput v-model="form.website" name="website" :label="t('Website')" type="url" dir="ltr" placeholder="https://" :maxlength="255" />
                    <TextInput v-model="form.phone" name="phone" :label="t('Phone')" type="tel" dir="ltr" :maxlength="20" />
                    <TextInput
                        v-model="form.slug"
                        name="slug"
                        :label="t('Slug')"
                        dir="ltr"
                        :maxlength="100"
                        :hint="t('Leave empty to make it from the English name.')"
                    />
                    <SelectInput v-if="statusOptions && form.status !== undefined" v-model="form.status" name="status" :label="t('Status')" :options="statusOptions" required />
                </div>
            </Card>
        </div>

        <div class="grid gap-4">
            <Card :title="t('Brand')">
                <div class="grid gap-4">
                    <ColorInput v-model="form.primary_color" name="primary_color" :label="t('Primary color')" required />
                    <ColorInput v-model="form.secondary_color" name="secondary_color" :label="t('Secondary color')" required />
                    <ImageUpload
                        v-model="form.logo"
                        name="logo"
                        v-model:removed="removedLogo"
                        :label="t('Logo')"
                        :hint="t('PNG, JPEG or WebP, up to 2 MB. Saved at most 600 pixels wide.')"
                        accept="image/jpeg,image/png,image/webp"
                        :limits="imageLimits"
                        :existing="logo"
                    />
                    <ImageUpload
                        v-model="form.favicon"
                        name="favicon"
                        v-model:removed="removedFavicon"
                        :label="t('Favicon')"
                        :hint="t('A square image. Saved at 64 × 64 pixels.')"
                        accept="image/jpeg,image/png,image/webp"
                        :limits="imageLimits"
                        :existing="favicon"
                    />
                </div>
            </Card>

            <Card :title="t('Employee profiles')">
                <Toggle
                    v-model="form.profile_approval_required"
                    name="profile_approval_required"
                    :label="t('Profile changes need approval')"
                    :hint="t('When on, an admin reviews what employees change in their own profile before it shows.')"
                />
            </Card>
        </div>
    </div>
</template>
