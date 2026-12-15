<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import IconInput from '@/Components/form/IconInput.vue';
import AuthHeading from '@/Components/layout/AuthHeading.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { KeyMinimalistic, ShieldKeyhole, Smartphone } from '@/lib/icons';

defineOptions({ layout: GuestLayout });

const recovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
</script>

<template>
    <Head :title="t('Two-factor code')" />
    <AuthHeading :icon="ShieldKeyhole" :title="t('Two-factor code')" />

    <AppForm :form="form" :warn-unsaved="false" class="space-y-5" @submit="form.post('/two-factor-challenge')">
        <IconInput v-if="!recovery" v-model="form.code" name="code" :icon="Smartphone" :label="t('Code from your authenticator app')" autocomplete="one-time-code" dir="ltr" autofocus />
        <IconInput v-else v-model="form.recovery_code" name="recovery_code" :icon="KeyMinimalistic" :label="t('Recovery code')" autocomplete="one-time-code" dir="ltr" autofocus />
        <button type="submit" :class="buttonClasses({ variant: 'primary', class: 'h-12 w-full rounded-xl text-[0.9375rem] font-semibold shadow-[0_12px_24px_-12px] shadow-brand-500/60' })" :disabled="form.processing" :aria-busy="form.processing">
            <span v-if="form.processing" class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden="true" />
            {{ t('Log in') }}
        </button>
    </AppForm>

    <button type="button" class="mt-8 block w-full text-center text-sm font-semibold text-brand-600 hover:text-brand-700 hover:underline hover:underline-offset-4 dark:text-brand-400 dark:hover:text-brand-300" @click="recovery = !recovery">
        {{ recovery ? t('Use a code from your app') : t('Use a recovery code') }}
    </button>
</template>
