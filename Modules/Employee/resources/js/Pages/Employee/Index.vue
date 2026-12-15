<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
import type { FileLimits } from '@/lib/fileLimits';
import { can, t } from '@/lib/i18n';
import { CircleCheck, Download, MinusSmall, Pencil, Restore, Trash2, Upload, UserRound } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import { employeeStatusTone } from './parts/employeeStatus';
import ImportDialog from './parts/ImportDialog.vue';
import ImportResultCard, { type ImportResult } from './parts/ImportResultCard.vue';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    name: string;
    photo_url: string | null;
    employee_number: string | null;
    job_title: string | null;
    department: string | null;
    company: string | null;
    work_phone: string | null;
    mobile_phone: string | null;
    extension: string | null;
    status: number;
    status_label: string;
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
    departmentOptions: Option[];
    allCompanies: boolean;
    importResult: ImportResult | null;
    csvColumns: string[];
    csvMaxRows: number;
    csvLimits: FileLimits;
}>();

const company = openedCompany();
const importOpen = ref(false);
const dataTable = ref<{ clearSelection: () => void }>();
const bulkError = ref<string | null>(null);
const canBulk = computed(() => can('Employee Update') || can('Employee Delete'));

const columns = computed<TableColumn[]>(() => [
    { key: 'name', label: t('Name') },
    { key: 'employee_number', label: t('Employee number'), sort: 'employee_number', toggleable: true },
    ...(props.allCompanies ? [{ key: 'company', label: t('Company') }] : []),
    { key: 'department', label: t('Department'), toggleable: true },
    { key: 'job_title', label: t('Job title'), toggleable: true },
    { key: 'mobile_phone', label: t('Mobile phone'), toggleable: true },
    { key: 'work_phone', label: t('Work phone'), toggleable: true, hidden: true },
    { key: 'extension', label: t('Extension'), toggleable: true, hidden: true },
    { key: 'status', label: t('Status'), sort: 'status' },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true, hidden: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true, hidden: true },
    ...(showsDeleted(props.table) ? [{ key: 'deleted_at', label: t('Deleted At') }] : []),
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { key: 'department', label: t('Department'), options: props.departmentOptions },
    { type: 'text', key: 'name', label: t('Name') },
    { type: 'text', key: 'employee_number', label: t('Employee number') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
    deletedFilter(),
]);

/** Activate, deactivate or delete the selected rows; every id is checked again on the server. */
async function bulk(action: 'activate' | 'deactivate' | 'delete', ids: (number | string)[]): Promise<void> {
    if (action === 'delete' && !(await confirm({ title: t('Delete :count employees?', { count: ids.length }), description: t('The employees leave the lists. Their data stays in the database.') }))) {
        return;
    }

    bulkError.value = null;
    router.post(
        route('employees.bulk'),
        { action, ids, company_id: company?.id ?? null },
        {
            preserveScroll: true,
            onSuccess: () => dataTable.value?.clearSelection(),
            onError: (errors) => (bulkError.value = Object.values(errors)[0] ?? null),
        },
    );
}

function restore(row: Row): void {
    router.put(route('employees.restore', row.id), {}, { preserveScroll: true });
}

async function remove(row: Row): Promise<void> {
    if (await confirm({ title: t('Delete :name?', { name: row.name }), description: t('The employee leaves the lists. Their data stays in the database.') })) {
        router.delete(route('employees.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Employees List')" :count="table.meta.total">
        <template #actions>
            <Button :href="route('employees.export')" external><Download class="size-4" />{{ t('Export') }}</Button>
            <Button v-if="can('Employee Create') && can('Employee Update')" @click="importOpen = true"><Upload class="size-4" />{{ t('Import') }}</Button>
            <Button v-if="can('Employee Create')" variant="primary" :href="route('employees.add')">{{ t('Add Employee') }}</Button>
        </template>
    </PageHeader>

    <ImportResultCard v-if="importResult" :key="JSON.stringify(importResult)" :result="importResult" />
    <ImportDialog v-model:open="importOpen" :columns="csvColumns" :max-rows="csvMaxRows" :company="company" :file-limits="csvLimits" />

    <DataTable
        ref="dataTable"
        :table="table"
        :columns="columns"
        :filters="filters"
        :selectable="canBulk && !showsDeleted(table)"
        :empty-title="t('No employees found')"
        :empty-text="t('Add the employees of the current company.')"
    >
        <template #bulk="{ selected }">
            <Button v-if="can('Employee Update')" size="sm" @click="bulk('activate', selected)"><CircleCheck class="size-4" />{{ t('Activate') }}</Button>
            <Button v-if="can('Employee Update')" size="sm" @click="bulk('deactivate', selected)"><MinusSmall class="size-4" />{{ t('Deactivate') }}</Button>
            <Button v-if="can('Employee Delete')" size="sm" variant="danger" @click="bulk('delete', selected)"><Trash2 class="size-4" />{{ t('Delete') }}</Button>
            <span v-if="bulkError" role="alert" class="text-danger">{{ bulkError }}</span>
        </template>
        <template #cell-name="{ row }">
            <span class="flex items-center gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full border border-line bg-surface">
                    <img v-if="row.photo_url" :src="row.photo_url" alt="" class="size-full object-cover" />
                    <UserRound v-else class="size-4.5 text-gray-400" />
                </span>
                <Link v-if="can('Employee Update') && row.can_update" :href="route('employees.edit', row.id)" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.name }}</Link>
                <span v-else class="font-medium">{{ row.name }}</span>
            </span>
        </template>
        <template #cell-employee_number="{ row }">
            <span dir="ltr" class="tabular text-muted">{{ row.employee_number }}</span>
        </template>
        <template #cell-mobile_phone="{ row }">
            <span dir="ltr" class="tabular">{{ row.mobile_phone }}</span>
        </template>
        <template #cell-work_phone="{ row }">
            <span dir="ltr" class="tabular">{{ row.work_phone }}</span>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="employeeStatusTone(row.status)" dot>{{ row.status_label }}</Badge>
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('Employee Update') && row.can_update" :href="route('employees.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <DropdownItem v-if="can('Employee Delete') && row.can_restore" @select="restore(row)"><Restore />{{ t('Restore') }}</DropdownItem>
                <DropdownSeparator v-if="can('Employee Delete') && row.can_delete" />
                <DropdownItem v-if="can('Employee Delete') && row.can_delete" destructive @select="remove(row)"><Trash2 />{{ t('Delete') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>
</template>
