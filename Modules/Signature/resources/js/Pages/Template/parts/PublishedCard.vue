<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import { can, t } from '@/lib/i18n';
import { CircleCheck } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';

/** What comes after publishing: copy it, or whatever is still missing before it can be copied. */
const props = defineProps<{ companyId: number; accounts: number; isGiven: boolean }>();

const url = route('signatures.index', openedCompany() === null ? { filter: { company: props.companyId } } : {});
</script>

<template>
    <section class="flex flex-wrap items-center gap-4 rounded-xl border border-success-200 bg-success-50 px-5 py-4 dark:border-success-500/25 dark:bg-success-500/10">
        <CircleCheck class="size-6 shrink-0 text-success dark:text-success-400" aria-hidden="true" />
        <div class="min-w-52 flex-1">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ t('The signature is published') }}</h2>
            <p class="mt-0.5 text-sm text-gray-700 dark:text-gray-300">
                <template v-if="accounts > 0">{{ t('Now copy it for each employee. Mail accounts that use it: :count', { count: accounts }) }}</template>
                <template v-else-if="isGiven">{{ t('Add the mail accounts of the employees, and each one gets this signature.') }}</template>
                <template v-else>{{ t('Nobody uses it yet. Choose who does in "Who uses it" below.') }}</template>
            </p>
        </div>
        <Button v-if="accounts > 0 && can('Signature View List')" variant="primary" :href="url">{{ t('Copy the signatures') }}</Button>
        <Button v-else-if="accounts === 0 && isGiven && can('Mail Account Create')" variant="primary" :href="route('accounts.add')">{{ t('Add Mail Account') }}</Button>
    </section>
</template>
