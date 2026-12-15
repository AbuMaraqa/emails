<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { controlClasses } from '@/Components/form/controlClasses';
import Button from '@/Components/ui/Button.vue';
import ChoiceButtons from '@/Components/ui/ChoiceButtons.vue';
import Fold from '@/Components/ui/Fold.vue';
import { copyHtml, copyText } from '@/lib/copyHtml';
import { t } from '@/lib/i18n';
import { CircleAlert, Download } from '@/lib/icons';

import SignatureFrame from '../../parts/SignatureFrame.vue';
import CopyButton from './CopyButton.vue';
import SignatureSteps from './SignatureSteps.vue';
import { signatureText } from './signatureText';
import TestCopyNotice from './TestCopyNotice.vue';
import type { AccountSignature } from './types';

/**
 * A finished signature to take away: how it looks, one button that copies it, and where to paste
 * it. For one mail account, or several to choose from. With none, the reason and the way to one.
 */
const props = defineProps<{ accounts: AccountSignature[] }>();

const email = ref(props.accounts[0]?.email);
const account = computed(() => props.accounts.find((item) => item.email === email.value) ?? props.accounts[0]);

const locale = ref('');
const signature = computed(() => account.value?.signatures.find((item) => item.locale === locale.value) ?? account.value?.signatures[0]);
const language = computed({ get: () => signature.value?.locale ?? '', set: (code) => (locale.value = code) });

const stepsOpen = ref(false);
const othersOpen = ref(false);
const refused = ref(false);

watch(signature, () => (refused.value = false));

function copied(): void {
    refused.value = false;
    stepsOpen.value = true;
}

function failed(): void {
    refused.value = true;
    othersOpen.value = true;
}

function download(): void {
    if (!signature.value || !account.value) return;

    const { html, dir, locale: code } = signature.value;
    const file = new Blob([`<!doctype html>\n<html lang="${code}" dir="${dir}">\n<head><meta charset="utf-8"><title>${account.value.email}</title></head>\n<body>${html}</body>\n</html>\n`], { type: 'text/html' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = `signature-${account.value.email.split('@')[0]}-${code}.html`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
</script>

<template>
    <div v-if="account" class="grid gap-4">
        <div v-if="accounts.length > 1 || account.signatures.length > 1" class="flex flex-wrap items-center gap-2">
            <select v-if="accounts.length > 1" v-model="email" :aria-label="t('Mail address')" dir="ltr" :class="[controlClasses, 'h-9 max-w-72 pe-8']">
                <option v-for="item in accounts" :key="item.email" :value="item.email">{{ item.email }}</option>
            </select>
            <ChoiceButtons v-if="account.signatures.length > 1" v-model="language" :label="t('Language')" :options="account.signatures.map((item) => ({ value: item.locale, label: item.native }))" />
        </div>

        <template v-if="signature">
            <div class="overflow-hidden rounded-lg border border-line">
                <SignatureFrame :html="signature.html" :dir="signature.dir" />
            </div>

            <TestCopyNotice v-if="!account.images_public" />

            <div><CopyButton variant="primary" :label="t('Copy the signature')" :copy="() => copyHtml(signature!.html, signatureText(signature!.html))" @copied="copied" @failed="failed" /></div>

            <p v-if="refused" role="alert" class="flex items-start gap-2 text-sm text-danger dark:text-error-400">
                <CircleAlert class="mt-0.5 size-4 shrink-0" />{{ t('The browser did not allow copying. Download the signature below, open the file, select everything in it and copy it.') }}
            </p>

            <div class="border-t border-line pt-4">
                <Fold v-model:open="stepsOpen" :title="t('How do I put it in my mail?')"><SignatureSteps /></Fold>
            </div>
            <div class="border-t border-line pt-4">
                <Fold v-model:open="othersOpen" :title="t('Other ways')">
                    <div class="flex flex-wrap gap-2">
                        <Button @click="download"><Download />{{ t('Download as a file') }}</Button>
                        <CopyButton :label="t('Copy the code')" :copy="() => copyText(signature!.html)" @failed="failed" />
                    </div>
                </Fold>
            </div>
        </template>

        <div v-else-if="account.reason" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">{{ account.reason.text }}</p>
            <Button v-if="account.reason.action" :href="account.reason.action.url">{{ account.reason.action.label }}</Button>
        </div>
    </div>
</template>
