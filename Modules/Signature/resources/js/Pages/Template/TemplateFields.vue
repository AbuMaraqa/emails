<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';

import ColorInput from '@/Components/form/ColorInput.vue';
import SelectInput from '@/Components/form/SelectInput.vue';
import TextareaInput from '@/Components/form/TextareaInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';

import type { TemplateForm, TemplateFormOptions } from './parts/types';

defineProps<{ form: InertiaForm<TemplateForm>; options: TemplateFormOptions }>();
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-2">
        <Card :title="t('Signature Template Information')">
            <div class="grid gap-4">
                <TextInput v-model="form.name" name="name" :label="t('Name')" required :maxlength="255" />
                <SelectInput v-model="form.layout" name="layout" :label="t('Layout')" :options="options.layouts" :hint="options.layouts.find((layout) => layout.value === form.layout)?.description" required />
                <Toggle v-model="form.is_locked" name="is_locked" :label="t('Employees cannot change the signature')" />
                <slot />
            </div>
        </Card>

        <Card :title="t('Settings')">
            <div class="grid gap-4 sm:grid-cols-2">
                <ColorInput v-model="form.settings.primary_color" name="settings.primary_color" :label="t('Primary color')" />
                <ColorInput v-model="form.settings.secondary_color" name="settings.secondary_color" :label="t('Secondary color')" />
                <ColorInput v-model="form.settings.text_color" name="settings.text_color" :label="t('Text color')" />
                <SelectInput v-model="form.settings.photo_shape" name="settings.photo_shape" :label="t('Photo shape')" :options="options.shapeOptions" />
                <SelectInput v-model="form.settings.name_size" name="settings.name_size" :label="t('Name size')" :options="options.sizeOptions" />
                <Toggle v-model="form.settings.secondary_name" name="settings.secondary_name" :label="t('The name in the other language too')" />
                <Toggle v-for="field in options.fieldOptions" :key="field.value" v-model="form.settings.show[field.value]" :name="`settings.show.${field.value}`" :label="field.label" />
                <div v-for="locale in options.locales" :key="locale.code" class="grid gap-4 sm:col-span-2" :dir="locale.dir">
                    <TextInput v-model="form.settings.slogan[locale.code]" :name="`settings.slogan.${locale.code}`" :label="`${t('Slogan')} (${locale.native})`" :maxlength="options.limits.slogan" />
                    <TextareaInput v-model="form.settings.disclaimer[locale.code]" :name="`settings.disclaimer.${locale.code}`" :label="`${t('Legal note')} (${locale.native})`" :maxlength="options.limits.disclaimer" />
                </div>
            </div>
        </Card>
    </div>
</template>
