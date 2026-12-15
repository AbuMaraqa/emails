<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import { can, t } from '@/lib/i18n';
import { CircleAlert, CircleCheck, Refresh } from '@/lib/icons';
import { route } from '@/lib/route';

import type { DnsCheckDetails, DnsRecordKey } from './types';

const props = defineProps<{ domainId: number; lastCheck: DnsCheckDetails | null; canCheck: boolean }>();

const checking = ref(false);

const rows: { key: DnsRecordKey; label: string; hint: string }[] = [
    { key: 'mx', label: 'MX', hint: t('Where mail for the domain is delivered.') },
    { key: 'spf', label: 'SPF', hint: t('Which servers may send mail for the domain.') },
    { key: 'dkim', label: 'DKIM', hint: t('The key that signs outgoing mail.') },
    { key: 'dmarc', label: 'DMARC', hint: t('What receivers do with mail that fails SPF or DKIM.') },
];

function checkNow(): void {
    router.post(route('domains.check', props.domainId), {}, {
        preserveScroll: true,
        onStart: () => (checking.value = true),
        onFinish: () => (checking.value = false),
    });
}
</script>

<template>
    <Card :title="t('DNS health')" :description="lastCheck ? t('Last checked :date', { date: lastCheck.checked_at ?? '' }) : t('This domain has not been checked yet.')">
        <template v-if="can('Domain Check DNS') && canCheck" #actions>
            <Button size="sm" :loading="checking" @click="checkNow"><Refresh />{{ t('Check now') }}</Button>
        </template>

        <p class="mb-4 text-sm text-muted">{{ t('The check only reads public DNS records. It changes nothing in DNS or on the mail server.') }}</p>

        <ul v-if="lastCheck" class="divide-y divide-line">
            <li v-for="row in rows" :key="row.key" class="grid gap-2 py-3 first:pt-0 last:pb-0 sm:grid-cols-[8rem_1fr]">
                <div>
                    <p class="font-medium" dir="ltr">{{ row.label }}</p>
                    <Badge :tone="lastCheck.records[row.key].ok === null ? 'neutral' : lastCheck.records[row.key].ok ? 'success' : 'danger'" class="mt-1">
                        <CircleCheck v-if="lastCheck.records[row.key].ok" class="size-3.5" />
                        <CircleAlert v-else class="size-3.5" />
                        {{ lastCheck.records[row.key].ok === null ? t('Could not check') : lastCheck.records[row.key].ok ? t('Correct') : t('Needs attention') }}
                    </Badge>
                </div>
                <div class="min-w-0 text-sm">
                    <p>{{ lastCheck.records[row.key].message }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ row.hint }}</p>
                    <p v-if="lastCheck.records[row.key].host" class="mt-2 text-xs text-muted" dir="ltr">{{ lastCheck.records[row.key].host }}</p>
                    <ul v-if="lastCheck.records[row.key].records.length" class="mt-1 grid gap-1" dir="ltr">
                        <li v-for="(record, index) in lastCheck.records[row.key].records" :key="index" class="rounded-md bg-surface px-2 py-1 font-mono text-xs break-all">{{ record }}</li>
                    </ul>
                </div>
            </li>
        </ul>
    </Card>
</template>
