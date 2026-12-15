<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import type { Option } from '@/Components/form/SelectInput.vue';
import DataTable from '@/Components/table/DataTable.vue';
import RowMenu from '@/Components/table/RowMenu.vue';
import Badge from '@/Components/ui/Badge.vue';
import DropdownItem from '@/Components/ui/DropdownItem.vue';
import DropdownSeparator from '@/Components/ui/DropdownSeparator.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { confirm } from '@/lib/confirm';
import { t } from '@/lib/i18n';
import { ChevronRight, CircleCheck, UserRound, X } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import ChangeValues, { type ChangeValue } from './parts/ChangeValues.vue';
import RejectDialog from './parts/RejectDialog.vue';

defineOptions({ layout: AdminLayout });

interface Row {
    id: number;
    employee: string;
    company: string | null;
    changes: { field: string; label: string; old: ChangeValue[]; new: ChangeValue[] }[];
    /** Null: no photo was sent. `new` is null once the photo became the employee's. */
    photo: { old: string | null; new: string | null } | null;
    status: number;
    status_label: string;
    reviewer: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    created_at: string | null;
    can_review: boolean;
}

const props = defineProps<{ table: TablePayload<Row>; statusOptions: Option[]; allCompanies: boolean }>();

const columns = computed<TableColumn[]>(() => [
    { key: 'employee', label: t('Employee'), class: 'align-top' },
    ...(props.allCompanies ? [{ key: 'company', label: t('Company'), class: 'align-top' }] : []),
    { key: 'changes', label: t('Requested changes'), class: 'align-top min-w-96' },
    { key: 'status', label: t('Status'), sort: 'status', class: 'align-top' },
    { key: 'created_at', label: t('Sent at'), sort: 'created_at', class: 'align-top whitespace-nowrap' },
    { key: 'reviewed_at', label: t('Reviewed at'), sort: 'reviewed_at', toggleable: true, class: 'align-top' },
]);

const filters = computed<TableFilter[]>(() => [
    { key: 'status', label: t('Status'), options: props.statusOptions },
    { type: 'text', key: 'employee', label: t('Employee') },
    { type: 'date-range', key: 'created_at', label: t('Sent at') },
    { type: 'date-range', key: 'reviewed_at', label: t('Reviewed at') },
]);

/** ProfileRequestStatus: 0 waiting, 1 approved, 2 rejected. */
function statusTone(status: number): 'warning' | 'success' | 'danger' {
    return ({ 1: 'success', 2: 'danger' } as const)[status as 1 | 2] ?? 'warning';
}

const rejecting = ref<Row | null>(null);
const rejectOpen = ref(false);

function reject(row: Row): void {
    rejecting.value = row;
    rejectOpen.value = true;
}

async function approve(row: Row): Promise<void> {
    if (
        await confirm({
            title: t('Approve the changes of :name?', { name: row.employee }),
            description: t('The employee\'s details change at once.'),
            confirmLabel: t('Approve'),
            tone: 'primary',
        })
    ) {
        router.post(route('profile-requests.approve', row.id), {}, { preserveScroll: true });
    }
}
</script>

<template>
    <PageHeader :title="t('Profile requests')" :count="table.meta.total" />

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No profile requests')" :empty-text="t('What employees ask to change in their details shows here.')">
        <template #cell-employee="{ row }">
            <span class="font-medium">{{ row.employee }}</span>
        </template>
        <template #cell-changes="{ row }">
            <dl class="grid gap-3">
                <div v-if="row.photo">
                    <dt class="mb-1 text-xs font-medium text-muted">{{ t('Photo') }}</dt>
                    <dd v-if="row.photo.new" class="flex items-center gap-3">
                        <span class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full border border-line bg-surface">
                            <img v-if="row.photo.old" :src="row.photo.old" :alt="t('Current photo')" width="64" height="64" class="size-full object-cover" />
                            <UserRound v-else class="size-7 text-gray-400" />
                        </span>
                        <ChevronRight class="size-4 shrink-0 text-muted rtl:rotate-180" />
                        <a :href="row.photo.new" target="_blank" rel="noopener" class="size-16 shrink-0 overflow-hidden rounded-full border border-brand">
                            <img :src="row.photo.new" :alt="t('New photo')" width="64" height="64" loading="lazy" class="size-full object-cover" />
                        </a>
                    </dd>
                    <dd v-else>{{ t('New photo') }}</dd>
                </div>
                <div v-for="change in row.changes" :key="change.field">
                    <dt class="mb-1 text-xs font-medium text-muted">{{ change.label }}</dt>
                    <dd class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                        <div class="min-w-0 text-muted"><span class="sr-only">{{ t('Current') }}</span><ChangeValues :values="change.old" /></div>
                        <ChevronRight class="size-4 shrink-0 text-muted rtl:rotate-180" />
                        <div class="min-w-0 font-medium"><span class="sr-only">{{ t('New') }}</span><ChangeValues :values="change.new" /></div>
                    </dd>
                </div>
            </dl>
        </template>
        <template #cell-status="{ row }">
            <Badge :tone="statusTone(row.status)" dot>{{ row.status_label }}</Badge>
            <p v-if="row.review_note" class="mt-2 max-w-60 text-xs whitespace-pre-line text-muted">{{ row.review_note }}</p>
        </template>
        <template #cell-reviewed_at="{ row }">
            <span class="whitespace-nowrap">{{ row.reviewed_at ?? '—' }}</span>
            <p v-if="row.reviewer" class="mt-1 text-xs text-muted">{{ row.reviewer }}</p>
        </template>
        <template #actions="{ row }">
            <RowMenu v-if="row.can_review">
                <DropdownItem @select="approve(row)"><CircleCheck />{{ t('Approve') }}</DropdownItem>
                <DropdownSeparator />
                <DropdownItem destructive @select="reject(row)"><X />{{ t('Reject') }}</DropdownItem>
            </RowMenu>
        </template>
    </DataTable>

    <RejectDialog v-if="rejecting" :key="rejecting.id" v-model:open="rejectOpen" :request="rejecting" />
</template>
