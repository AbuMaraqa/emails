<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import { can, t } from '@/lib/i18n';
import { route } from '@/lib/route';

/**
 * The mail accounts this employee is responsible for; each opens its own page.
 */
defineProps<{ accounts: { id: number; email: string; type_label: string; status: number; status_label: string }[] }>();

/** AccountStatus: 1 active, 2 suspended, 9 deleted on the server, 0 pending. */
function statusTone(status: number): 'success' | 'warning' | 'danger' | 'neutral' {
    return ({ 1: 'success', 2: 'warning', 9: 'danger' } as const)[status as 1 | 2 | 9] ?? 'neutral';
}
</script>

<template>
    <Card :title="t('Mail accounts')">
        <template v-if="can('Mail Account Create')" #actions>
            <Button size="sm" :href="route('accounts.add')">{{ t('Add Mail Account') }}</Button>
        </template>

        <ul v-if="accounts.length" class="divide-y divide-line">
            <li v-for="account in accounts" :key="account.id" class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                <Link v-if="can('Mail Account Update')" :href="route('accounts.edit', account.id)" dir="ltr" class="truncate font-medium text-brand-600 hover:underline dark:text-brand-400">{{ account.email }}</Link>
                <span v-else dir="ltr" class="truncate font-medium">{{ account.email }}</span>
                <span class="flex items-center gap-2">
                    <Badge>{{ account.type_label }}</Badge>
                    <Badge :tone="statusTone(account.status)" dot>{{ account.status_label }}</Badge>
                </span>
            </li>
        </ul>
        <p v-else class="text-sm text-muted">{{ t('No mail accounts are linked to this employee yet.') }}</p>
    </Card>
</template>
