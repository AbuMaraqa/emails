<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

import Button from '@/Components/ui/Button.vue';
import { can, t } from '@/lib/i18n';
import { PenNewSquare } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';

export interface CompanySignature {
    template_id: number | null;
    is_published: boolean;
    accounts_count: number;
}

/** The company's signature in one line: make it, finish it or change it. */
const props = defineProps<{ companyId: number; signature: CompanySignature; hasLogo: boolean }>();

const current = openedCompany();

const text = computed(() => {
    if (props.signature.is_published) {
        return { title: t('The company has a signature'), hint: t('Mail accounts signed with it: :count', { count: props.signature.accounts_count }) };
    }

    if (props.signature.template_id !== null) {
        return { title: t('The signature is not published yet'), hint: t('It is saved as a draft. Publish it to give it to the employees.') };
    }

    return {
        title: t('This company has no signature yet'),
        hint: props.hasLogo ? t('We make a ready one with the company logo and colors. You see it before it is published.') : t('Add the company logo below and save it first, so it shows in the signature.'),
    };
});

/** In "All companies" the list is narrowed to this one. */
const signaturesUrl = route('signatures.index', current === null ? { filter: { company: props.companyId } } : {});

/** A template opens inside its own company: an admin working in another one is moved to it first. */
function open(url: string): void {
    if (current === null || current.id === props.companyId) {
        router.visit(url);

        return;
    }

    router.put(route('current-company.update'), { company_id: props.companyId }, { onSuccess: () => router.visit(url) });
}
</script>

<template>
    <section class="flex flex-wrap items-center gap-4 rounded-xl border border-line bg-card px-5 py-4 shadow-card">
        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400"><PenNewSquare class="size-5.5" aria-hidden="true" /></span>
        <div class="min-w-52 flex-1">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ text.title }}</h2>
            <p class="mt-0.5 text-sm text-muted">{{ text.hint }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <Button v-if="signature.accounts_count > 0 && can('Signature View List')" variant="primary" @click="open(signaturesUrl)">{{ t('Copy the signatures') }}</Button>
            <Button v-if="signature.template_id === null && can('Signature Template Create')" variant="primary" @click="open(route('templates.add', { company: companyId }))">{{ t('Create the signature') }}</Button>
            <Button v-else-if="signature.template_id !== null && can('Signature Template View')" :variant="signature.is_published ? 'secondary' : 'primary'" @click="open(route('templates.edit', signature.template_id))">
                {{ signature.is_published ? t('Change the signature') : t('Finish and publish it') }}
            </Button>
        </div>
    </section>
</template>
