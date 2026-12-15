<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import { confirm } from '@/lib/confirm';
import { can, t } from '@/lib/i18n';
import { CircleAlert } from '@/lib/icons';
import { route } from '@/lib/route';

export interface ServerActions {
    supported: boolean;
    log: { id: number; operation: string; status: number; status_label: string; message: string | null; created_at: string | null }[];
}

type ActionKey = 'create' | 'suspend' | 'activate' | 'reset-password' | 'delete';

/**
 * What can be asked of the mail server for this mailbox. With no server API (ManualProvider) the
 * buttons stay disabled and say why; the record itself is never changed from here.
 */
const props = defineProps<{ accountId: number; email: string; suspended: boolean; actions: ServerActions }>();

const items: { key: ActionKey; label: string; permission: string }[] = [
    { key: 'create', label: 'Create on server', permission: 'Mail Account Create On Server' },
    { key: 'suspend', label: 'Suspend on server', permission: 'Mail Account Suspend' },
    { key: 'activate', label: 'Activate on server', permission: 'Mail Account Suspend' },
    { key: 'reset-password', label: 'Reset password', permission: 'Mail Account Reset Password' },
    { key: 'delete', label: 'Delete on server', permission: 'Mail Account Delete On Server' },
];

const operationLabels: Record<string, string> = {
    createMailbox: 'Create on server',
    suspendMailbox: 'Suspend on server',
    activateMailbox: 'Activate on server',
    resetMailboxPassword: 'Reset password',
    deleteMailbox: 'Delete on server',
    pullIdentity: 'Signature delivered to Roundcube',
};

/** Suspend shows for a working mailbox, Activate for a suspended one. */
function shown(key: ActionKey): boolean {
    if (key === 'suspend') return !props.suspended;
    if (key === 'activate') return props.suspended;

    return true;
}

async function run(key: ActionKey): Promise<void> {
    if (key !== 'delete') {
        router.post(route(`accounts.server.${key}`, props.accountId), {}, { preserveScroll: true });

        return;
    }

    const confirmed = await confirm({
        title: t('Delete :name on the server?', { name: props.email }),
        description: t('The mailbox and all its mail are removed from the mail server. This cannot be undone.'),
        typeToConfirm: props.email,
    });

    if (confirmed) {
        router.post(route('accounts.server.delete', props.accountId), { confirm_email: props.email }, { preserveScroll: true });
    }
}
</script>

<template>
    <Card :title="t('Server actions')" :description="t('Actions on the mailbox itself, on the mail server.')">
        <div
            v-if="!actions.supported"
            class="mb-4 flex items-start gap-2.5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300"
        >
            <CircleAlert class="mt-0.5 size-4.5 shrink-0" />
            <span>{{ t('Not supported by this server yet. The platform only keeps the record; make these changes on the mail server itself.') }}</span>
        </div>

        <div class="flex flex-wrap gap-2">
            <template v-for="item in items" :key="item.key">
                <Button
                    v-if="can(item.permission) && shown(item.key)"
                    :variant="item.key === 'delete' ? 'danger' : 'secondary'"
                    :disabled="!actions.supported"
                    @click="run(item.key)"
                >
                    {{ t(item.label) }}
                </Button>
            </template>
        </div>

        <div v-if="actions.log.length" class="mt-5 border-t border-line pt-4">
            <h3 class="mb-2 text-sm font-semibold">{{ t('Recent server requests') }}</h3>
            <ul class="grid gap-2 text-sm">
                <li v-for="entry in actions.log" :key="entry.id" class="flex flex-wrap items-center gap-2">
                    <span class="tabular text-muted" dir="ltr">{{ entry.created_at }}</span>
                    <span class="font-medium">{{ t(operationLabels[entry.operation] ?? entry.operation) }}</span>
                    <Badge :tone="entry.status === 1 ? 'success' : entry.status === 2 ? 'danger' : 'warning'" dot>{{ entry.status_label }}</Badge>
                    <span v-if="entry.message" class="text-muted">{{ entry.message }}</span>
                </li>
            </ul>
        </div>
    </Card>
</template>
