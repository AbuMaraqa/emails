<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { can, t } from '@/lib/i18n';
import { Pencil } from '@/lib/icons';
import { route } from '@/lib/route';

import { domainStatusTone } from './parts/domainStatus';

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
    };
}>();
</script>

<template>
    <PageHeader :title="domain.name" :parents="[{ title: t('Domains List'), href: route('domains.index') }]">
        <template #actions>
            <Button v-if="can('Domain Update') && domain.can_update" :href="route('domains.edit', domain.id)"><Pencil />{{ t('Edit') }}</Button>
        </template>
    </PageHeader>

    <Card :title="t('Domain Information')">
        <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-muted">{{ t('Domain name') }}</dt>
                <dd class="mt-1 font-medium" dir="ltr">{{ domain.name }}</dd>
            </div>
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
</template>
