<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import Tabs from '@/Components/ui/Tabs.vue';
import { t } from '@/lib/i18n';

export interface DepartmentForm {
    translations: Record<string, { name: string }>;
    status: number;
    sort_order: number | string | null;
}

export interface LocaleInfo {
    code: string;
    native: string;
    dir: 'rtl' | 'ltr';
}

const props = defineProps<{
    form: InertiaForm<DepartmentForm>;
    locales: LocaleInfo[];
    statusOptions: Option[];
}>();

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
        <Card :title="t('Department Information')" class="lg:col-span-2">
            <Tabs :tabs="tabs">
                <template v-for="locale in locales" :key="locale.code" #[locale.code]>
                    <div class="grid gap-4" :dir="locale.dir">
                        <TextInput v-model="form.translations[locale.code].name" :label="t('Name')" required :maxlength="255" :error="errors[`translations.${locale.code}.name`]" />
                    </div>
                </template>
            </Tabs>
        </Card>

        <Card :title="t('Status')">
            <div class="grid gap-4">
                <SelectInput v-model="form.status" :label="t('Status')" :options="statusOptions" required :error="form.errors.status" />
                <TextInput v-model="form.sort_order" :label="t('Order')" type="number" min="0" max="65535" dir="ltr" :hint="t('Smaller numbers come first.')" :error="form.errors.sort_order" />
            </div>
        </Card>
    </div>
</template>
