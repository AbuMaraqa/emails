<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Fold from '@/Components/ui/Fold.vue';
import { confirm } from '@/lib/confirm';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

import type { TemplateVersionRow } from './types';

/** Everything published before, to go back to one of them. Going back publishes it again. */
const props = defineProps<{ templateId: number; versions: TemplateVersionRow[]; canRestore: boolean; affectedAccounts: number; unsaved: boolean }>();
const emit = defineEmits<{ restored: [] }>();

async function restore(version: TemplateVersionRow): Promise<void> {
    const description = [t('Accounts whose signature changes: :count', { count: props.affectedAccounts }), ...(props.unsaved ? [t('You lose the changes you have not saved.')] : [])].join('. ');

    if (await confirm({ title: t('Go back to version :version?', { version: version.version }), description, confirmLabel: t('Go back to it'), tone: 'primary' })) {
        router.post(route('templates.rollback', props.templateId), { version_id: version.id }, { preserveScroll: true, onSuccess: () => emit('restored') });
    }
}
</script>

<template>
    <Card>
        <Fold :title="t('Earlier versions')" :description="t('Every time you publish, a version is kept. You can go back to any of them.')">
            <ul class="divide-y divide-line">
                <li v-for="version in versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-3 py-2.5 text-sm first:pt-0 last:pb-0">
                    <span>
                        <span class="font-medium">{{ t('Version :version', { version: version.version }) }}</span>
                        <span class="ms-2 text-muted"><span dir="ltr" class="tabular">{{ version.published_at }}</span><template v-if="version.published_by"> · {{ version.published_by }}</template></span>
                    </span>
                    <Badge v-if="version.is_current" tone="success" dot>{{ t('In use now') }}</Badge>
                    <Button v-else-if="canRestore" size="sm" @click="restore(version)">{{ t('Go back to it') }}</Button>
                </li>
            </ul>
        </Fold>
    </Card>
</template>
