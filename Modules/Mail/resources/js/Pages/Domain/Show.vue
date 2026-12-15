<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { can, t } from '@/lib/i18n';
import { Pencil } from '@/lib/icons';
import { route } from '@/lib/route';

import DnsHealthBadges from './parts/DnsHealthBadges.vue';
import DnsHealthCard from './parts/DnsHealthCard.vue';
import { domainStatusTone } from './parts/domainStatus';
import type { DnsCheckDetails, DnsHealth } from './parts/types';

defineOptions({ layout: AdminLayout });

defineProps<{
    domain: {
        id: number;
        name: string;
        company: string | null;
        dkim_selector: string | null;
        status: number;
        status_label: string;
        verified_at: string | null;
        last_checked_at: string | null;
        created_at: string | null;
        can_update: boolean;
        can_check: boolean;
    };
    lastCheck: DnsCheckDetails | null;
    history: (DnsHealth & { id: number; checked_at: string | null })[];
}>();
</script>

<template>
    <PageHeader :title="domain.name" :parents="[{ title: t('Domains List'), href: route('domains.index') }]">
        <template #actions>
            <Button v-if="can('Domain Update') && domain.can_update" :href="route('domains.edit', domain.id)"><Pencil />{{ t('Edit') }}</Button>
        </template>
    </PageHeader>

    <div class="grid items-start gap-4 lg:grid-cols-3">
        <div class="grid gap-4 lg:col-span-2">
            <DnsHealthCard :domain-id="domain.id" :last-check="lastCheck" :can-check="domain.can_check" />
        </div>

        <div class="grid gap-4">
            <Card :title="t('Domain Information')">
                <dl class="grid gap-4 text-sm">
                    <div>
                        <dt class="text-muted">{{ t('Company') }}</dt>
                        <dd class="mt-1 font-medium">{{ domain.company ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted">{{ t('Status') }}</dt>
                        <dd class="mt-1"><Badge :tone="domainStatusTone(domain.status)" dot>{{ domain.status_label }}</Badge></dd>
                    </div>
                    <div>
                        <dt class="text-muted">{{ t('DKIM selector') }}</dt>
                        <dd class="mt-1 font-medium" dir="ltr">{{ domain.dkim_selector ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted">{{ t('Verified at') }}</dt>
                        <dd class="mt-1 font-medium">{{ domain.verified_at ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted">{{ t('Last checked') }}</dt>
                        <dd class="mt-1 font-medium">{{ domain.last_checked_at ?? '—' }}</dd>
                    </div>
                </dl>
            </Card>

            <Card v-if="history.length" :title="t('Recent checks')" :description="t('Checks are kept for 90 days.')">
                <ul class="grid gap-2 text-sm">
                    <li v-for="check in history" :key="check.id" class="flex flex-wrap items-center justify-between gap-2">
                        <span class="tabular text-muted">{{ check.checked_at }}</span>
                        <DnsHealthBadges :health="check" />
                    </li>
                </ul>
            </Card>
        </div>
    </div>
</template>
