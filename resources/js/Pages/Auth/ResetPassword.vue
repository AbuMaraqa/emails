<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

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

    <form class="space-y-5" novalidate @submit.prevent="form.post('/reset-password')">
        <IconInput v-model="form.email" :icon="Letter" :label="t('Email')" type="email" autocomplete="username" dir="ltr" required :error="form.errors.email" />
        <IconInput v-model="form.password" :icon="LockPassword" :label="t('New password')" type="password" autocomplete="new-password" dir="ltr" required autofocus :error="form.errors.password" />
        <IconInput v-model="form.password_confirmation" :icon="LockPassword" :label="t('Confirm the password')" type="password" autocomplete="new-password" dir="ltr" required />
        <button type="submit" :class="buttonClasses({ variant: 'primary', class: 'h-12 w-full rounded-xl text-[0.9375rem] font-semibold shadow-[0_12px_24px_-12px] shadow-brand-500/60' })" :disabled="form.processing" :aria-busy="form.processing">
            <span v-if="form.processing" class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden="true" />
            {{ t('Save the new password') }}
        </button>
    </form>
</template>
