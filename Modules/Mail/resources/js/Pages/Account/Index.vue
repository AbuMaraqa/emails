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
import { Pencil, Restore, Trash2 } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import { accountStatusTone } from './parts/accountStatus';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    email: string;
    employee: string | null;
    company: string | null;
    type: number;
    type_label: string;
    status: number;
    status_label: string;
    quota_mb: number | null;
    created_at: string | null;
    updated_at: string | null;
    can_update: boolean;
    can_delete: boolean;
    can_restore: boolean;
    deleted_at: string | null;
}

const props = defineProps<{
    table: TablePayload<Row>;
    statusOptions: Option[];
    typeOptions: Option[];
    domainOptions: Option[];
    allCompanies: boolean;
}>();

const columns = computed<TableColumn[]>(() => [
    { key: 'email', label: t('Mail address'), sort: 'email' },
    { key: 'employee', label: t('Employee') },
    ...(props.allCompanies ? [{ key: 'company', label: t('Company') }] : []),
    { key: 'type', label: t('Type'), sort: 'type' },
    { key: 'status', label: t('Status'), sort: 'status' },
    { key: 'quota_mb', label: t('Quota (MB)'), sort: 'quota_mb', toggleable: true },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true, hidden: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true, hidden: true },
    ...(showsDeleted(props.table) ? [{ key: 'deleted_at', label: t('Deleted At') }] : []),
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { key: 'type', label: t('Type'), options: props.typeOptions },
    { key: 'domain', label: t('Domain'), options: props.domainOptions },
    { type: 'text', key: 'email', label: t('Mail address') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
    deletedFilter(),
]);

function restore(row: Row): void {
    router.put(route('accounts.restore', row.id), {}, { preserveScroll: true });
}

async function remove(row: Row): Promise<void> {
    const confirmed = await confirm({
        title: t('Delete the record of :name?', { name: row.email }),
        description: t('Only the record is deleted here. The mailbox on the mail server and its mail are not touched.'),
    });

    if (confirmed) {
        router.delete(route('accounts.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Mail Accounts List')" :count="table.meta.total">
        <template #actions>
            <Button v-if="can('Mail Account Create')" variant="primary" :href="route('accounts.add')">{{ t('Add Mail Account') }}</Button>
        </template>
    </PageHeader>

    <DataTable
        :table="table"
        :columns="columns"
        :filters="filters"
        :empty-title="t('No mail accounts found')"
        :empty-text="t('Record the mailboxes of the current company and link each one to its employee.')"
    >
        <template #cell-email="{ row }">
            <Link v-if="can('Mail Account Update') && row.can_update" :href="route('accounts.edit', row.id)" dir="ltr" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.email }}</Link>
            <span v-else dir="ltr" class="font-medium">{{ row.email }}</span>
        </template>
        <template #cell-type="{ row }">
            <Badge>{{ row.type_label }}</Badge>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="accountStatusTone(row.status)" dot>{{ row.status_label }}</Badge>
        </template>
        <template #cell-quota_mb="{ row }">
            <span dir="ltr" class="tabular">{{ row.quota_mb?.toLocaleString('en') }}</span>
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('Mail Account Update') && row.can_update" :href="route('accounts.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <DropdownItem v-if="can('Mail Account Delete') && row.can_restore" @select="restore(row)"><Restore />{{ t('Restore') }}</DropdownItem>
                <DropdownSeparator v-if="can('Mail Account Delete') && row.can_delete" />
                <DropdownItem v-if="can('Mail Account Delete') && row.can_delete" destructive @select="remove(row)"><Trash2 />{{ t('Delete record') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>
</template>
