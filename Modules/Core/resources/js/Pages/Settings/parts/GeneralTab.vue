<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';

import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';

import DashboardThemeCard from './DashboardThemeCard.vue';
import type { SettingsForm } from './types';

defineProps<{ form: InertiaForm<SettingsForm>; colorPresets: string[]; localeOptions: Option[] }>();
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-2">
        <Card :title="t('General Site Info')">
            <div class="space-y-4">
                <TextInput v-model="form.site_name" :label="t('Site Name')" required :maxlength="255" :error="form.errors.site_name" />
                <SelectInput
                    v-model="form.default_locale"
                    :label="t('Default language')"
                    :hint="t('Opens for visitors who have not chosen a language yet.')"
                    :options="localeOptions"
                    required
                    :error="form.errors.default_locale"
                />
            </div>
        </Card>
        <DashboardThemeCard :form="form" :color-presets="colorPresets" />
    </div>
</template>
