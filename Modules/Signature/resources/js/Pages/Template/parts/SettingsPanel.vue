<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import ColorInput from '@/Components/form/ColorInput.vue';
import SelectInput from '@/Components/form/SelectInput.vue';
import TextareaInput from '@/Components/form/TextareaInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Card from '@/Components/ui/Card.vue';
import Fold from '@/Components/ui/Fold.vue';
import { t } from '@/lib/i18n';

import CompanyColorInput from './CompanyColorInput.vue';
import LayoutPicker from './LayoutPicker.vue';
import type { TemplateForm, TemplateFormOptions } from './types';

/**
 * The template's settings: the layout and the two colours first, everything else folded. A choice
 * the layout cannot show is left out, and kept for when another layout is chosen.
 */
const props = defineProps<{
    form: InertiaForm<TemplateForm>;
    options: TemplateFormOptions;
    companyColors: { primary_color: string; secondary_color: string };
}>();

/** The images each layout has a place for. */
const IMAGES: Record<string, string[]> = { 'photo-side': ['photo', 'logo'], 'logo-side': ['logo'], compact: [] };

const fits = (field: string): boolean => !['photo', 'logo'].includes(field) || (IMAGES[props.form.layout] ?? []).includes(field);
const fields = computed(() => props.options.fieldOptions.filter((field) => fits(field.value)));
</script>

<template>
    <Card :title="t('Look')">
        <div class="grid gap-5">
            <LayoutPicker v-model="form.layout" :layouts="options.layouts" />
            <div class="grid gap-4 sm:grid-cols-2">
                <CompanyColorInput v-model="form.settings.primary_color" name="settings.primary_color" :label="t('Primary color')" :company-color="companyColors.primary_color" />
                <CompanyColorInput v-model="form.settings.secondary_color" name="settings.secondary_color" :label="t('Secondary color')" :company-color="companyColors.secondary_color" />
            </div>

            <div class="grid gap-4 border-t border-line pt-4">
                <Fold :title="t('What shows in the signature')" :description="t('Photo, phones, address and the rest. What an employee does not have is left out by itself.')">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <Toggle v-for="field in fields" :key="field.value" v-model="form.settings.show[field.value]" :name="`settings.show.${field.value}`" :label="field.label" />
                    </div>
                </Fold>
            </div>

            <div class="border-t border-line pt-4">
                <Fold :title="t('Extra texts')" :description="t('A line about the company, or a legal note under the signature.')">
                    <div class="grid gap-4">
                        <div v-for="locale in options.locales" :key="locale.code" class="grid gap-4" :dir="locale.dir">
                            <TextInput v-model="form.settings.slogan[locale.code]" :name="`settings.slogan.${locale.code}`" :label="`${t('Line under the signature')} (${locale.native})`" :maxlength="options.limits.slogan" />
                            <TextareaInput v-model="form.settings.disclaimer[locale.code]" :name="`settings.disclaimer.${locale.code}`" :label="`${t('Legal note')} (${locale.native})`" :maxlength="options.limits.disclaimer" />
                        </div>
                    </div>
                </Fold>
            </div>

            <div class="border-t border-line pt-4">
                <Fold :title="t('More options')">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <TextInput v-model="form.name" name="name" class="sm:col-span-2" :label="t('Name in your list')" :hint="t('Only you see it. It does not show in the signature.')" required :maxlength="255" />
                        <SelectInput v-if="fits('photo')" v-model="form.settings.photo_shape" name="settings.photo_shape" :label="t('Photo shape')" :options="options.shapeOptions" />
                        <SelectInput v-model="form.settings.name_size" name="settings.name_size" :label="t('Name size')" :options="options.sizeOptions" />
                        <ColorInput v-model="form.settings.text_color" name="settings.text_color" :label="t('Text color')" />
                        <Toggle v-model="form.settings.secondary_name" name="settings.secondary_name" class="sm:col-span-2" :label="t('The name in the other language too')" />
                    </div>
                </Fold>
            </div>
        </div>
    </Card>
</template>
