<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

import AppForm from '@/Components/form/AppForm.vue';
import IconInput from '@/Components/form/IconInput.vue';
import AuthHeading from '@/Components/layout/AuthHeading.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { Letter, LockPassword } from '@/lib/icons';

defineOptions({ layout: GuestLayout });

const props = defineProps<{ email: string; token: string }>();

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <Head :title="t('Choose a new password')" />
    <AuthHeading :icon="LockPassword" :title="t('Choose a new password')" />

    <AppForm :form="form" :warn-unsaved="false" class="space-y-5" @submit="form.post('/reset-password')">
        <IconInput v-model="form.email" name="email" :icon="Letter" :label="t('Email')" type="email" autocomplete="username" dir="ltr" required />
        <IconInput v-model="form.password" name="password" :icon="LockPassword" :label="t('New password')" type="password" autocomplete="new-password" dir="ltr" required autofocus />
        <IconInput v-model="form.password_confirmation" name="password_confirmation" :icon="LockPassword" :label="t('Confirm the password')" type="password" autocomplete="new-password" dir="ltr" required />
        <button type="submit" :class="buttonClasses({ variant: 'primary', class: 'h-12 w-full rounded-xl text-[0.9375rem] font-semibold shadow-[0_12px_24px_-12px] shadow-brand-500/60' })" :disabled="form.processing" :aria-busy="form.processing">
            <span v-if="form.processing" class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden="true" />
            {{ t('Save the new password') }}
        </button>
    </AppForm>
</template>
