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
import { can, t } from '@/lib/i18n';
import { Buildings, CircleCheck, Inbox, MinusSmall, Pencil, Trash2 } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    name: string;
    slug: string;
    website: string | null;
    logo_url: string | null;
    primary_color: string;
    status: number;
    status_label: string;
    users_count: number;
    created_at: string | null;
    updated_at: string | null;
    can_update: boolean;
    can_change_status: boolean;
    can_delete: boolean;
}

const props = defineProps<{ table: TablePayload<Row>; statusOptions: Option[] }>();

/** CompanyStatus: 1 active, 0 inactive, 2 archived. */
const ACTIVE = 1;
const INACTIVE = 0;
const ARCHIVED = 2;

const statusTone = (status: number): 'success' | 'neutral' | 'warning' => (status === ACTIVE ? 'success' : status === ARCHIVED ? 'warning' : 'neutral');

const columns = computed<TableColumn[]>(() => [
    { key: 'name', label: t('Name') },
    { key: 'slug', label: t('Slug'), sort: 'slug', toggleable: true },
    { key: 'website', label: t('Website'), toggleable: true },
    { key: 'users_count', label: t('Admins'), toggleable: true },
    { key: 'status', label: t('Status'), sort: 'status' },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true, hidden: true },
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { type: 'text', key: 'name', label: t('Name') },
    { type: 'text', key: 'slug', label: t('Slug') },
    { type: 'boolean', key: 'profile_approval_required', label: t('Profile changes need approval') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
]);

function setStatus(row: Row, status: number): void {
    router.put(route('companies.status', row.id), { status }, { preserveScroll: true });
}

async function archive(row: Row): Promise<void> {
    if (await confirm({ title: t('Archive :name?', { name: row.name }), description: t('Its people cannot open it until you activate it again. Nothing is deleted.') })) {
        setStatus(row, ARCHIVED);
    }
}

async function deactivate(row: Row): Promise<void> {
    if (await confirm({ title: t('Deactivate :name?', { name: row.name }), description: t('Its people cannot open it until you activate it again. Nothing is deleted.') })) {
        setStatus(row, INACTIVE);
    }
}

async function remove(row: Row): Promise<void> {
    if (await confirm({ title: t('Delete :name?', { name: row.name }), description: t('The company leaves the lists. Its data stays in the database.') })) {
        router.delete(route('companies.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Companies List')" :count="table.meta.total">
        <template #actions>
            <Button v-if="can('Company Create')" variant="primary" :href="route('companies.add')">{{ t('Add Company') }}</Button>
        </template>
    </PageHeader>

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No companies found')" :empty-text="t('Add the companies whose mail this platform manages.')">
        <template #cell-name="{ row }">
            <span class="flex items-center gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface">
                    <img v-if="row.logo_url" :src="row.logo_url" alt="" class="size-full object-contain" />
                    <Buildings v-else class="size-4.5" :style="{ color: row.primary_color }" />
                </span>
                <Link v-if="can('Company Update') && row.can_update" :href="route('companies.edit', row.id)" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.name }}</Link>
                <span v-else class="font-medium">{{ row.name }}</span>
            </span>
        </template>
        <template #cell-slug="{ row }">
            <span dir="ltr" class="text-muted">{{ row.slug }}</span>
        </template>
        <template #cell-website="{ row }">
            <a v-if="row.website" :href="row.website" target="_blank" rel="noopener" dir="ltr" class="text-brand-600 hover:underline dark:text-brand-400">{{ row.website }}</a>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="statusTone(row.status)" dot>{{ row.status_label }}</Badge>
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('Company Update') && row.can_update" :href="route('companies.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <template v-if="can('Company Update') && row.can_change_status">
                    <DropdownItem v-if="row.status !== ACTIVE" @select="setStatus(row, ACTIVE)"><CircleCheck />{{ t('Activate') }}</DropdownItem>
                    <DropdownItem v-if="row.status === ACTIVE" @select="deactivate(row)"><MinusSmall />{{ t('Deactivate') }}</DropdownItem>
                    <DropdownItem v-if="row.status !== ARCHIVED" @select="archive(row)"><Inbox />{{ t('Archive') }}</DropdownItem>
                </template>
                <DropdownSeparator v-if="can('Company Delete') && row.can_delete" />
                <DropdownItem v-if="can('Company Delete') && row.can_delete" destructive @select="remove(row)"><Trash2 />{{ t('Delete') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>
</template>
