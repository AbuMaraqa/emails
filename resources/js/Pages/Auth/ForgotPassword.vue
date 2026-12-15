<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import AppForm from '@/Components/form/AppForm.vue';
import IconInput from '@/Components/form/IconInput.vue';
import AuthHeading from '@/Components/layout/AuthHeading.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { ChevronRight, CircleCheck, KeyMinimalistic, Letter } from '@/lib/icons';

defineOptions({ layout: GuestLayout });
defineProps<{ status?: string }>();

const form = useForm({ email: '' });
</script>

<template>
    <Head :title="t('Forgot your password?')" />
    <AuthHeading :icon="KeyMinimalistic" :title="t('Forgot your password?')" :intro="t('Enter your email and we will send you a link to choose a new password.')" />

    <p v-if="status" role="status" class="mb-6 flex items-start gap-2.5 rounded-xl bg-success-50 px-4 py-3 text-sm text-success-700 ring-1 ring-success-100 dark:bg-success-500/10 dark:text-success-400 dark:ring-success-500/20">
        <CircleCheck class="mt-0.5 size-[1.125rem] shrink-0" aria-hidden="true" />
        {{ status }}
    </p>

    <AppForm :form="form" :warn-unsaved="false" class="space-y-5" @submit="form.post('/forgot-password')">
        <IconInput v-model="form.email" name="email" :icon="Letter" :label="t('Email')" type="email" placeholder="name@example.com" autocomplete="username" dir="ltr" required autofocus />
        <button type="submit" :class="buttonClasses({ variant: 'primary', class: 'h-12 w-full rounded-xl text-[0.9375rem] font-semibold shadow-[0_12px_24px_-12px] shadow-brand-500/60' })" :disabled="form.processing" :aria-busy="form.processing">
            <span v-if="form.processing" class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden="true" />
            {{ t('Send reset link') }}
        </button>
    </AppForm>

    <Link href="/login" class="mt-8 flex items-center justify-center gap-1.5 text-sm font-semibold text-brand-600 hover:text-brand-700 hover:underline hover:underline-offset-4 dark:text-brand-400 dark:hover:text-brand-300">
        <ChevronRight class="size-4 ltr:rotate-180" aria-hidden="true" />
        {{ t('Back to log in') }}
    </Link>
</template>
