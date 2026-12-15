<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import SelectInput from '@/Components/form/SelectInput.vue';
import { t } from '@/lib/i18n';

import type { AccountForm } from '../AccountFields.vue';

/** The languages of the account's signature: one, or all of them with the main one chosen. */
const props = defineProps<{ form: InertiaForm<AccountForm>; locales: { code: string; native: string }[] }>();

const BOTH = 'both';
const form = computed(() => props.form);
const languages = computed(() => props.locales.map((locale) => ({ value: locale.code, label: locale.native })));

const choice = computed<string>({
    get: () => (form.value.signature_locales.length > 1 ? BOTH : form.value.signature_locales[0]),
    set(value) {
        form.value.signature_locales = value === BOTH ? props.locales.map((locale) => locale.code) : [value];

        // The main one is always one of the chosen.
        if (!form.value.signature_locales.includes(form.value.default_signature_locale)) {
            form.value.default_signature_locale = form.value.signature_locales[0];
        }
    },
});
</script>

<template>
    <SelectInput v-model="choice" name="signature_locales" :label="t('Signature language')" :options="[...languages, { value: BOTH, label: t('Both languages') }]" required />
    <SelectInput
        v-if="form.signature_locales.length > 1"
        v-model="form.default_signature_locale"
        name="default_signature_locale"
        :label="t('Main language')"
        :hint="t('The one that is copied first.')"
        :options="languages"
        required
    />
</template>
