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
import { Copy, Pencil, Restore, Trash2 } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import type { LayoutOption, TemplateRow } from './parts/types';

defineOptions({ layout: AdminLayout });

interface Row extends TemplateRow {
    accounts_count: number;
    created_at: string | null;
    updated_at: string | null;
    deleted_at: string | null;
    can_update: boolean;
    can_publish: boolean;
    can_delete: boolean;
    can_restore: boolean;
}

const props = defineProps<{ table: TablePayload<Row>; statusOptions: Option[]; layouts: LayoutOption[]; allCompanies: boolean }>();

/** TemplateStatus: 1 published, 2 archived. */
const PUBLISHED = 1;
const ARCHIVED = 2;

const company = openedCompany();

const columns = computed<TableColumn[]>(() => [
    { key: 'name', label: t('Name'), sort: 'name' },
    { key: 'company', label: t('Company') },
    { key: 'layout_label', label: t('Layout'), toggleable: true },
    { key: 'status', label: t('Status'), sort: 'status' },
    { key: 'version', label: t('Version'), toggleable: true },
    { key: 'accounts_count', label: t('Accounts') },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true, hidden: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true },
    ...(showsDeleted(props.table) ? [{ key: 'deleted_at', label: t('Deleted At') }] : []),
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { key: 'layout', label: t('Layout'), options: props.layouts },
    { type: 'boolean', key: 'shared', label: t('For every company') },
    { type: 'text', key: 'name', label: t('Name') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
    deletedFilter(),
]);

function duplicate(row: Row): void {
    router.post(route('templates.duplicate', row.id), { company_id: company?.id ?? null });
}

function restore(row: Row): void {
    router.put(route('templates.restore', row.id), {}, { preserveScroll: true });
}

async function archive(row: Row): Promise<void> {
    if (await confirm({ title: t('Archive :name?', { name: row.name }), description: t('The accounts that use it lose their signature, or get the next template. Publishing it again brings it back.') })) {
        router.put(route('templates.archive', row.id), {}, { preserveScroll: true });
    }
}

async function remove(row: Row): Promise<void> {
    if (await confirm({ title: t('Delete :name?', { name: row.name }), description: t('The template leaves the lists. Its data stays in the database.') })) {
        router.delete(route('templates.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Signature Templates List')" :count="table.meta.total">
        <template #actions>
            <Button v-if="can('Signature Template Create')" variant="primary" :href="route('templates.add')">{{ t('Add Signature Template') }}</Button>
        </template>
    </PageHeader>

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No signature templates found')" :empty-text="t('Add a template, then publish it: every account that uses it gets its signature.')">
        <template #cell-name="{ row }">
            <Link v-if="can('Signature Template View') && !row.deleted_at" :href="route('templates.edit', row.id)" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.name }}</Link>
            <span v-else class="font-medium">{{ row.name }}</span>
        </template>
        <template #cell-company="{ row }">
            <Badge v-if="row.is_shared" tone="neutral">{{ t('For every company') }}</Badge>
            <span v-else>{{ row.company }}</span>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="row.status === PUBLISHED ? 'success' : row.status === ARCHIVED ? 'warning' : 'neutral'" dot>{{ row.status_label }}</Badge>
            <span v-if="row.status === PUBLISHED && row.has_unpublished_changes" class="ms-2 text-xs text-muted">{{ t('Unpublished changes') }}</span>
        </template>
        <template #cell-version="{ row }">
            <span v-if="row.version" class="tabular">{{ row.version }}</span>
            <span v-else class="text-muted">{{ t('Not published yet') }}</span>
        </template>
        <template #cell-accounts_count="{ row }">
            <span class="tabular">{{ row.accounts_count }}</span>
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('Signature Template Update') && row.can_update" :href="route('templates.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <DropdownItem v-if="can('Signature Template Create') && !row.deleted_at" @select="duplicate(row)"><Copy />{{ t('Duplicate') }}</DropdownItem>
                <DropdownItem v-if="can('Signature Template Publish') && row.can_publish && row.status === PUBLISHED" @select="archive(row)">{{ t('Archive') }}</DropdownItem>
                <DropdownItem v-if="can('Signature Template Delete') && row.can_restore" @select="restore(row)"><Restore />{{ t('Restore') }}</DropdownItem>
                <DropdownSeparator v-if="can('Signature Template Delete') && row.can_delete" />
                <DropdownItem v-if="can('Signature Template Delete') && row.can_delete" destructive @select="remove(row)"><Trash2 />{{ t('Delete') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>
</template>
