<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Modal from '@/Components/ui/Modal.vue';
import { t } from '@/lib/i18n';
import { Letter } from '@/lib/icons';
import { route } from '@/lib/route';

/**
 * The employee's sign-in to their own area. Inviting e-mails them a link to choose a password;
 * inviting again sends a new link to the same address.
 */
const props = defineProps<{ employeeId: number; account: { email: string } | null; defaultEmail?: string | null }>();

const open = ref(false);
const form = useForm<{ email: string }>({ email: props.account?.email ?? props.defaultEmail ?? '' });

function submit(): void {
    form.post(route('employees.invite', props.employeeId), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Card :title="t('Employee area')" :description="t('The employee signs in to see their profile and mail accounts.')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p v-if="account" class="text-sm">
                {{ t('Signs in with') }}
                <span dir="ltr" class="font-medium">{{ account.email }}</span>
            </p>
            <p v-else class="text-sm text-muted">{{ t('Not invited yet.') }}</p>
            <Button @click="open = true"><Letter class="size-4" />{{ account ? t('Send the invitation again') : t('Invite') }}</Button>
        </div>

        <Modal v-model:open="open" :title="t('Invite to the employee area')" :description="t('We e-mail the employee a link to choose a password.')">
            <form class="grid gap-4" @submit.prevent="submit">
                <TextInput
                    v-model="form.email"
                    :label="t('Email')"
                    type="email"
                    dir="ltr"
                    required
                    autocomplete="off"
                    :disabled="!!account"
                    :hint="account ? t('The invitation goes to the address the employee already signs in with.') : t('Use the employee\'s own mailbox, not a shared one.')"
                    :error="form.errors.email"
                />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button @click="open = false">{{ t('Cancel') }}</Button>
                    <Button variant="primary" type="submit" :loading="form.processing">{{ t('Send the invitation') }}</Button>
                </div>
            </form>
        </Modal>
    </Card>
</template>
