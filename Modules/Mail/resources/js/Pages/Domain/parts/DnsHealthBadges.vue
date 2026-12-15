<script setup lang="ts">
import { t } from '@/lib/i18n';

import type { DnsHealth, DnsRecordKey } from './types';

defineProps<{ health: DnsHealth | null }>();

const keys: { key: DnsRecordKey; label: string }[] = [
    { key: 'mx', label: 'MX' },
    { key: 'spf', label: 'SPF' },
    { key: 'dkim', label: 'DKIM' },
    { key: 'dmarc', label: 'DMARC' },
];
</script>

<template>
    <span v-if="health" class="inline-flex flex-wrap gap-1" dir="ltr">
        <span
            v-for="item in keys"
            :key="item.key"
            class="rounded px-1.5 py-0.5 text-[11px] leading-4 font-semibold"
            :class="
                health[item.key] === null
                    ? 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300'
                    : health[item.key]
                      ? 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-400'
                      : 'bg-error-50 text-error-700 dark:bg-error-500/15 dark:text-error-400'
            "
            :title="health[item.key] === null ? t('Could not check') : health[item.key] ? t('Correct') : t('Needs attention')"
            >{{ item.label }}</span
        >
    </span>
    <span v-else class="text-sm text-muted">{{ t('Not checked yet') }}</span>
</template>
