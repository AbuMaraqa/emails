<script setup lang="ts">
import { computed, ref } from 'vue';

import type { Option } from '@/Components/form/SelectInput.vue';
import DataTable from '@/Components/table/DataTable.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { copyHtml } from '@/lib/copyHtml';
import { can, t } from '@/lib/i18n';
import { Eye } from '@/lib/icons';
import { route } from '@/lib/route';
import type { TableColumn, TableFilter, TablePayload } from '@/types/table';

import CopyButton from './parts/CopyButton.vue';
import SignatureCard from './parts/SignatureCard.vue';
import SignatureReason from './parts/SignatureReason.vue';
import { signatureText } from './parts/signatureText';
import TestCopyNotice from './parts/TestCopyNotice.vue';
import type { AccountSignature } from './parts/types';

defineOptions({ layout: AdminLayout });

interface Row extends AccountSignature {
    id: number;
    employee: string | null;
    company: string | null;
    /** When Roundcube got the signature as it is now; null while it has not. */
    delivered_at: string | null;
}

const props = defineProps<{ table: TablePayload<Row>; domainOptions: Option[]; companyOptions: Option[]; allCompanies: boolean; roundcube: boolean }>();

const columns = computed<TableColumn[]>(() => [
    { key: 'employee', label: t('Employee') },
    // Beside the name: on a phone the rest is off the screen.
    { key: 'signature', label: t('The signature') },
    { key: 'email', label: t('Mail address'), sort: 'email' },
    ...(props.allCompanies ? [{ key: 'company', label: t('Company') }] : []),
]);

const filters = computed<TableFilter[]>(() => [
    { type: 'boolean', key: 'ready', label: t('Has a signature'), trueLabel: t('Yes'), falseLabel: t('No') },
    ...(props.allCompanies ? [{ key: 'company', label: t('Company'), options: props.companyOptions }] : []),
    { key: 'domain', label: t('Domain'), options: props.domainOptions },
    { type: 'text', key: 'email', label: t('Mail address') },
]);

/** The signature that is open: its look, its languages and where to paste it. */
const shownId = ref<number | null>(null);
/** Read from the list: after another try it shows the new one. */
const shown = computed(() => props.table.data.find((row) => row.id === shownId.value) ?? null);
const isOpen = computed({
    get: () => shown.value !== null,
    set: (open) => {
        if (!open) shownId.value = null;
    },
});
</script>

<template>
    <PageHeader :title="t('Employee signatures')" :count="table.meta.total" :description="t('Copy each employee\'s signature and paste it in their mail. An employee also finds it on their own page.')" />

    <TestCopyNotice v-if="table.data.some((row) => !row.images_public)" class="mb-4" />

    <DataTable :table="table" :columns="columns" :filters="filters" :empty-title="t('No mail accounts yet')" :empty-text="t('Each mail account gets a signature. Add the first one, then come back here.')">
        <template v-if="can('Mail Account Create')" #empty>
            <Button :href="route('accounts.add')">{{ t('Add Mail Account') }}</Button>
        </template>
        <template #cell-employee="{ row }">
            <span v-if="row.employee" class="font-medium">{{ row.employee }}</span>
            <span v-else class="text-muted">{{ t('No employee') }}</span>
        </template>
        <template #cell-email="{ row }">
            <span dir="ltr">{{ row.email }}</span>
        </template>
        <template #cell-signature="{ row }">
            <div v-if="row.signatures.length" class="flex flex-wrap items-center gap-2">
                <CopyButton size="sm" variant="primary" :label="t('Copy the signature')" :copy="() => copyHtml(row.signatures[0].html, signatureText(row.signatures[0].html))" @failed="shownId = row.id" />
                <Button size="sm" @click="shownId = row.id"><Eye />{{ t('View') }}</Button>
                <Badge v-for="signature in row.signatures.length > 1 ? row.signatures : []" :key="signature.locale">{{ signature.native }}</Badge>
            </div>
            <p v-if="roundcube && row.signatures.length" class="mt-1.5 text-xs text-muted">
                <template v-if="row.delivered_at">{{ t('Delivered to Roundcube') }} <span class="tabular" dir="ltr">{{ row.delivered_at }}</span></template>
                <template v-else>{{ t('Has not reached it yet') }}</template>
            </p>
            <SignatureReason v-if="row.reason" :class="{ 'mt-2': row.signatures.length }" :reason="row.reason" size="sm" />
        </template>
    </DataTable>

    <Modal v-model:open="isOpen" :title="shown?.employee ?? shown?.email ?? ''" :description="shown?.employee ? shown.email : undefined" width="max-w-2xl">
        <SignatureCard v-if="shown" :key="shown.email" :accounts="[shown]" />
    </Modal>
</template>
