<script setup lang="ts">
import { ref, watch } from 'vue';

import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import { t } from '@/lib/i18n';
import { Copy, KeyMinimalistic, Refresh } from '@/lib/icons';
import { useAppForm } from '@/lib/useAppForm';

import AppForm from './AppForm.vue';
import IconInput from './IconInput.vue';

/**
 * Staff set a new password for a user: a strong one is suggested, shown in clear so
 * it can be copied and handed over; their other sessions end on save.
 */
const props = defineProps<{ action: string | null; name?: string }>();

const open = defineModel<boolean>('open', { required: true });

const form = useAppForm('put', () => props.action ?? '', { password: '' });
const copied = ref(false);

// No look-alike letters (l, 1, O, 0): the password is read out or typed by hand.
const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

function generate(): void {
    const bytes = crypto.getRandomValues(new Uint32Array(12));
    form.password = Array.from(bytes, (byte) => ALPHABET[byte % ALPHABET.length]).join('');
    copied.value = false;
}

watch(open, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        generate();
    }
});

async function copy(): Promise<void> {
    await navigator.clipboard?.writeText(form.password);
    copied.value = true;
}

function submit(): void {
    if (!props.action) return;

    form.submit({ preserveScroll: true, onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('Reset password')" :description="name">
        <AppForm id="password-reset-form" :form="form" :warn-unsaved="false" class="space-y-4" @submit="submit">
            <IconInput v-model="form.password" name="password" :icon="KeyMinimalistic" :label="t('New password')" type="text" dir="ltr" autocomplete="off" required />
            <div class="flex flex-wrap gap-2">
                <Button size="sm" @click="generate"><Refresh />{{ t('Suggest another') }}</Button>
                <Button size="sm" @click="copy"><Copy />{{ copied ? t('Copied') : t('Copy') }}</Button>
            </div>
            <p class="rounded-lg bg-warning-50 px-3.5 py-2.5 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
                {{ t('They are signed out everywhere, and sign in with this password from now on. Send it to them privately.') }}
            </p>
        </AppForm>

        <template #footer>
            <Button @click="open = false">{{ t('Cancel') }}</Button>
            <Button type="submit" form="password-reset-form" variant="primary" :loading="form.processing">{{ t('Save the new password') }}</Button>
        </template>
    </Modal>
</template>
