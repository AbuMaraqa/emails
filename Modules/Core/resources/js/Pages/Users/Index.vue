<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import PasswordResetModal from '@/Components/form/PasswordResetModal.vue';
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
import { Eye, KeyMinimalistic, Pencil, Trash2 } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import UserViewModal from './parts/UserViewModal.vue';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    name: string;
    email: string;
    status: number;
    status_label: string;
    roles: { name: string; label: string }[];
    companies: { id: number; name: string }[];
    created_at: string | null;
    updated_at: string | null;
    can_manage: boolean;
    /** False when the account also works in a company the signed-in admin does not manage. */
    can_manage_account: boolean;
}

const props = defineProps<{ table: TablePayload<Row>; roleOptions: Option[]; statusOptions: Option[]; companyOptions: Option[] }>();

const viewing = ref<Row | null>(null);
const resetting = ref<Row | null>(null);
const resetOpen = ref(false);

function resetPassword(row: Row): void {
    resetting.value = row;
    resetOpen.value = true;
}
const viewOpen = computed({
    get: () => viewing.value !== null,
    set: (open: boolean) => {
        if (!open) viewing.value = null;
    },
});

const columns = computed<TableColumn[]>(() => [
    { key: 'name', label: t('Name'), sort: 'name' },
    { key: 'email', label: t('Email'), sort: 'email' },
    { key: 'roles', label: t('Roles') },
    { key: 'companies', label: t('Companies'), toggleable: true },
    { key: 'status', label: t('Status') },
    { key: 'created_at', label: t('Created At'), sort: 'created_at', toggleable: true },
    { key: 'updated_at', label: t('Updated At'), sort: 'updated_at', toggleable: true, hidden: true },
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'role', label: t('Roles'), options: props.roleOptions },
    { key: 'company', label: t('Company'), options: props.companyOptions },
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { type: 'text', key: 'name', label: t('Name') },
    { type: 'text', key: 'email', label: t('Email') },
    { type: 'date-range', key: 'created_at', label: t('Created At') },
]);

async function remove(row: Row): Promise<void> {
    if (await confirm({ title: t('Delete :name?', { name: row.name }), description: t('This cannot be undone.') })) {
        router.delete(route('users.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Users List')" :count="table.meta.total">
        <template #actions>
            <Button v-if="can('User Create')" variant="primary" :href="route('users.add')">{{ t('Add User') }}</Button>
        </template>
    </PageHeader>

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No users found')" :empty-text="t('Add the people who manage the platform.')">
        <template #cell-name="{ row }">
            <Link v-if="can('User Update') && row.can_manage" :href="route('users.edit', row.id)" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ row.name }}</Link>
            <template v-else>{{ row.name }}</template>
        </template>
        <template #cell-email="{ row }">
            <span dir="ltr">{{ row.email }}</span>
        </template>
        <template #cell-roles="{ row }">
            <span class="flex flex-wrap gap-1">
                <Badge v-for="role in row.roles" :key="role.name" :tone="role.name === 'Super Admin' ? 'danger' : 'brand'">{{ role.label }}</Badge>
            </span>
        </template>
        <template #cell-companies="{ row }">
            <span class="flex flex-wrap gap-1">
                <Badge v-for="company in row.companies" :key="company.id">{{ company.name }}</Badge>
            </span>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="row.status === 1 ? 'success' : 'neutral'">{{ row.status_label }}</Badge>
        </template>
        <template #actions="{ row }">
            <RowMenu>
                <DropdownItem v-if="can('User View')" @select="viewing = row"><Eye />{{ t('View') }}</DropdownItem>
                <DropdownItem v-if="can('User Update') && row.can_manage" :href="route('users.edit', row.id)"><Pencil />{{ t('Edit') }}</DropdownItem>
                <DropdownItem v-if="can('User Update') && row.can_manage_account" @select="resetPassword(row)"><KeyMinimalistic />{{ t('Reset password') }}</DropdownItem>
                <DropdownSeparator v-if="can('User Delete') && row.can_manage_account" />
                <DropdownItem v-if="can('User Delete') && row.can_manage_account" destructive @select="remove(row)"><Trash2 />{{ t('Delete') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>

    <UserViewModal v-if="viewing" v-model:open="viewOpen" :user="viewing" />
    <PasswordResetModal v-model:open="resetOpen" :action="resetting ? route('users.password', resetting.id) : null" :name="resetting?.name" />
</template>
