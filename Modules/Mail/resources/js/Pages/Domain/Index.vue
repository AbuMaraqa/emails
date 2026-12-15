<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

import type { Option } from '@/Components/form/SelectInput.vue';
import DataTable from '@/Components/table/DataTable.vue';
import RowMenu from '@/Components/table/RowMenu.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DropdownItem from '@/Components/ui/DropdownItem.vue';
import DropdownSeparator from '@/Components/ui/DropdownSeparator.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { confirm } from '@/lib/confirm';
import { deletedFilter, showsDeleted } from '@/lib/deletedRecords';
import { can, t } from '@/lib/i18n';
import { Eye, Pencil, Refresh, Restore, Trash2 } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import DnsHealthBadges from './parts/DnsHealthBadges.vue';
import { domainStatusTone } from './parts/domainStatus';
import type { DnsHealth } from './parts/types';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    name: string;
    company: string | null;
    dkim_selector: string | null;
    status: number;
    status_label: string;
    last_checked_at: string | null;
    health: DnsHealth | null;
    created_at: string | null;
    updated_at: string | null;
    can_update: boolean;
    can_check: boolean;
    can_delete: boolean;
    can_restore: boolean;
    deleted_at: string | null;
}

const props = defineProps<{ table: TablePayload<Row>; statusOptions: Option[]; companyOptions: Option[] }>();

const columns = computed<TableColumn[]>(() => [
    { key: 'name', label: t('Domain name'), sort: 'name' },
    { key: 'company', label: t('Company') },
    { key: 'status', label: t('Status'), sort: 'status' },
    { key: 'health', label: t('DNS health') },
    { key: 'dkim_selector', label: t('DKIM selector'), toggleable: true, hidden: true },
    { key: 'last_checked_at', label: t('Last checked'), sort: 'last_checked_at', toggleable: true },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true, hidden: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true, hidden: true },
    ...(showsDeleted(props.table) ? [{ key: 'deleted_at', label: t('Deleted At') }] : []),
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { key: 'company', label: t('Company'), options: props.companyOptions },
    { type: 'text', key: 'name', label: t('Domain name') },
    { type: 'date-range', key: 'last_checked_at', label: t('Last checked') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
    deletedFilter(),
]);

function checkNow(row: Row): void {
    router.post(route('domains.check', row.id), {}, { preserveScroll: true });
}

function restore(row: Row): void {
    router.put(route('domains.restore', row.id), {}, { preserveScroll: true });
}

async function remove(row: Row): Promise<void> {
    if (await confirm({ title: t('Delete :name?', { name: row.name }), description: t('The domain leaves the lists. Nothing changes on the mail server or in DNS.') })) {
        router.delete(route('domains.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Domains List')" :count="table.meta.total">
        <template #actions>
            <Button v-if="can('Domain Create')" variant="primary" :href="route('domains.add')">{{ t('Add Domain') }}</Button>
        </template>
    </PageHeader>

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No domains found')" :empty-text="t('Add the mail domains of each company.')">
        <template #cell-name="{ row }">
            <Link v-if="can('Domain View') && !row.deleted_at" :href="route('domains.show', row.id)" dir="ltr" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.name }}</Link>
            <span v-else dir="ltr" class="font-medium">{{ row.name }}</span>
        </template>
        <template #cell-dkim_selector="{ row }">
            <span dir="ltr" class="text-muted">{{ row.dkim_selector }}</span>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="domainStatusTone(row.status)" dot>{{ row.status_label }}</Badge>
        </template>
        <template #cell-health="{ row }">
            <DnsHealthBadges :health="row.health" />
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('Domain View') && !row.deleted_at" :href="route('domains.show', row.id)"><Eye />{{ t('View') }}</DropdownItem>
                <DropdownItem v-if="can('Domain Check DNS') && row.can_check" @select="checkNow(row)"><Refresh />{{ t('Check now') }}</DropdownItem>
                <DropdownItem v-if="can('Domain Update') && row.can_update" :href="route('domains.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <DropdownItem v-if="can('Domain Delete') && row.can_restore" @select="restore(row)"><Restore />{{ t('Restore') }}</DropdownItem>
                <DropdownSeparator v-if="can('Domain Delete') && row.can_delete" />
                <DropdownItem v-if="can('Domain Delete') && row.can_delete" destructive @select="remove(row)"><Trash2 />{{ t('Delete') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>
</template>
