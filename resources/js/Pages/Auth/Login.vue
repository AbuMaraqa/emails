<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import AppForm from '@/Components/form/AppForm.vue';
import IconInput from '@/Components/form/IconInput.vue';
import AuthHeading from '@/Components/layout/AuthHeading.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { CircleCheck, ChevronLeft, Letter, LockPassword, ShieldKeyhole } from '@/lib/icons';

defineOptions({ layout: GuestLayout });
defineProps<{ status?: string }>();

const form = useForm({ email: '', password: '', remember: false });

function submit(): void {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head :title="t('Log in')" />
    <AuthHeading :icon="ShieldKeyhole" :title="t('Welcome back')" :intro="t('Sign in to manage companies, mailboxes and signatures.')" />

    <p v-if="status" role="status" class="mb-6 flex items-start gap-2.5 rounded-xl bg-success-50 px-4 py-3 text-sm text-success-700 ring-1 ring-success-100 dark:bg-success-500/10 dark:text-success-400 dark:ring-success-500/20">
        <CircleCheck class="mt-0.5 size-[1.125rem] shrink-0" aria-hidden="true" />
        {{ status }}
    </p>

    <AppForm :form="form" :warn-unsaved="false" class="space-y-5" @submit="submit">
        <IconInput v-model="form.email" name="email" :icon="Letter" :label="t('Email')" type="email" placeholder="name@example.com" autocomplete="username" dir="ltr" required autofocus />
        <IconInput v-model="form.password" name="password" :icon="LockPassword" :label="t('Password')" type="password" placeholder="••••••••" autocomplete="current-password" dir="ltr" required />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-gray-700 select-none dark:text-gray-300">
                <input v-model="form.remember" type="checkbox" class="size-[1.125rem] cursor-pointer rounded accent-brand-500" />
                {{ t('Remember me') }}
            </label>
            <Link href="/forgot-password" class="text-sm font-semibold text-brand-600 hover:text-brand-700 hover:underline hover:underline-offset-4 dark:text-brand-400 dark:hover:text-brand-300">
                {{ t('Forgot your password?') }}
            </Link>
        </div>

        <button type="submit" :class="buttonClasses({ variant: 'primary', class: 'group h-12 w-full rounded-xl text-[0.9375rem] font-semibold shadow-[0_12px_24px_-12px] shadow-brand-500/60' })" :disabled="form.processing" :aria-busy="form.processing">
            <span v-if="form.processing" class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden="true" />
            {{ t('Log in') }}
            <ChevronLeft v-if="!form.processing" class="size-4 transition-transform group-hover:-translate-x-0.5 ltr:rotate-180 ltr:group-hover:translate-x-0.5" aria-hidden="true" />
        </button>
    </AppForm>

    <p class="mt-8 flex items-center justify-center gap-2 border-t border-gray-100 pt-6 text-xs text-gray-400 dark:border-gray-800 dark:text-gray-500">
        <ShieldKeyhole class="size-4" aria-hidden="true" />
        {{ t('For administrators only. Your session is protected.') }}
    </p>
</template>
