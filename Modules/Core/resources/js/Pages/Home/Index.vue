<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Card from '@/Components/ui/Card.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { t } from '@/lib/i18n';

defineOptions({ layout: AdminLayout });

/**
 * The admin home. It greets the user only: the real dashboard, with counts from the database,
 * comes with the Mail and Signature modules. No placeholder numbers.
 */
const page = usePage();
const name = computed(() => (page.props.auth as { user: { name: string } | null } | undefined)?.user?.name ?? '');
const today = new Intl.DateTimeFormat((typeof document !== 'undefined' && document.documentElement.lang) || 'ar', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());
</script>

<template>
    <PageHeader :title="t('Dashboard')" :description="today" />

    <Card>
        <div class="p-5">
            <h2 class="text-lg font-semibold text-ink">{{ t('Welcome, :name', { name }) }}</h2>
            <p class="mt-1 text-sm text-muted">{{ t('From here you manage companies, employees, mailboxes and email signatures.') }}</p>
        </div>
    </Card>
</template>
