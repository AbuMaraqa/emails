<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import FormActions from '@/Components/form/FormActions.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { confirm } from '@/lib/confirm';
import { t } from '@/lib/i18n';
import { CircleAlert } from '@/lib/icons';
import { openedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import AssignmentsForm from './parts/AssignmentsForm.vue';
import PublishedCard from './parts/PublishedCard.vue';
import SettingsPanel from './parts/SettingsPanel.vue';
import SignaturePreview from './parts/SignaturePreview.vue';
import type { TemplateAssignments, TemplateCompany, TemplateDetails, TemplateForm, TemplateFormOptions, TemplateVersionRow } from './parts/types';
import VersionsPanel from './parts/VersionsPanel.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps<
    TemplateFormOptions & {
        template: TemplateDetails;
        versions: TemplateVersionRow[];
        can: { update: boolean; publish: boolean; assign: boolean; duplicate: boolean; delete: boolean };
        affectedAccounts: number;
        company: TemplateCompany | null;
        assignments: TemplateAssignments | null;
        departmentOptions: Option[];
        domainOptions: Option[];
        employeeOptions: Option[];
    }
>();

/** TemplateStatus: 1 published. */
const PUBLISHED = 1;

const saved = (): TemplateForm => ({
    name: props.template.name,
    layout: props.template.layout,
    is_locked: props.template.is_locked,
    // A copy: the form writes into it, and the page keeps what was saved.
    settings: JSON.parse(JSON.stringify(props.template.settings)),
});
const form = useAppForm<TemplateForm>('put', route('templates.update', props.template.id), saved());

/** What the template was when its form was filled: the server saves over nothing newer. */
const revision = ref(props.template.revision);
form.transform((data) => ({ ...data, revision: revision.value }));

/** The page heard of a newer one (a refused save brings it): the screen stays as it is until asked. */
const isStale = computed(() => props.template.revision !== revision.value);

/** The form as the server has it now: after a save, and after going back to an earlier version. */
async function showSaved(): Promise<void> {
    await nextTick();
    revision.value = props.template.revision;
    form.defaults(saved());
    form.reset();
    form.clearErrors();
}

async function showNewer(): Promise<void> {
    const lost = form.isDirty ? t('You lose the changes you have not saved.') : undefined;

    if (!lost || (await confirm({ title: t('Show the newer signature?'), description: lost, confirmLabel: t('Show the newer one') }))) {
        router.reload({ onSuccess: showSaved });
    }
}

const isPublished = computed(() => props.template.status === PUBLISHED && !props.template.has_unpublished_changes && !form.isDirty && !isStale.value);
/** Someone is meant to use it, with or without a mail account yet. */
const isGiven = computed(() => {
    const given = props.assignments;

    return given !== null && (given.company || given.departments.length + given.domains.length + given.employees.length > 0);
});
/** The preview shows what is on the screen: until then nothing is published. */
const isShown = ref(false);

const canPublish = computed(() => !isPublished.value && !isStale.value && isShown.value && !form.processing);

const preview = computed(() => ({
    templateId: props.template.id,
    layout: form.layout,
    settings: form.settings,
    companyId: props.company?.id ?? null,
    employeeOptions: props.employeeOptions,
    locales: props.locales,
}));

const companyColors = computed(() => props.company ?? { primary_color: '#1B2A5E', secondary_color: '#A88433' });

// What the preview shows is what is published: the screen goes with the request.
async function publish(): Promise<void> {
    const description = props.affectedAccounts > 0 ? t('Accounts whose signature changes: :count', { count: props.affectedAccounts }) : t('No mail account uses it yet, so nobody\'s signature changes.');

    if (await confirm({ title: t('Publish this signature?'), description, confirmLabel: t('Publish'), tone: 'primary' })) {
        form.post(route('templates.publish', props.template.id), { preserveScroll: true, onSuccess: showSaved });
    }
}

function duplicate(): void {
    router.post(route('templates.duplicate', props.template.id), { company_id: openedCompany()?.id ?? null });
}
</script>

<template>
    <PageHeader :title="template.name" :parents="[{ title: t('Signature Templates List'), href: route('templates.index') }]">
        <template #actions>
            <Badge v-if="isPublished" tone="success" dot>{{ t('Published') }}</Badge>
            <Badge v-else tone="warning" dot>{{ template.version ? t('Unpublished changes') : t('Not published yet') }}</Badge>
            <Button v-if="!can.update && can.duplicate && company" @click="duplicate">{{ t('Make a copy for :company', { company: company.name }) }}</Button>
        </template>
    </PageHeader>

    <div v-if="isStale" role="alert" class="mb-6 flex flex-wrap items-center gap-3 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
        <CircleAlert class="size-4.5 shrink-0" />
        <span class="min-w-52 flex-1">{{ t('Someone changed this signature after you opened the page. What is on your screen is still here, but it cannot be saved over the newer one.') }}</span>
        <Button size="sm" @click="showNewer">{{ t('Show the newer one') }}</Button>
    </div>

    <PublishedCard v-if="isPublished && company" class="mb-6" :company-id="company.id" :accounts="affectedAccounts" :is-given="isGiven" />
    <p v-if="!can.update" class="mb-6 rounded-xl border border-line bg-card px-4 py-3 text-sm text-muted">{{ t('You can use this signature as it is, or make a copy of it and change the copy.') }}</p>

    <AppForm v-if="can.update" :form="form" @submit="form.submit({ preserveScroll: true, onSuccess: showSaved })">
        <div class="grid items-start gap-6 xl:grid-cols-2">
            <SignaturePreview v-model:current="isShown" class="xl:sticky xl:top-20 xl:order-last" v-bind="preview" />
            <SettingsPanel :form="form" :options="props" :company-colors="companyColors" />
        </div>
        <FormActions :processing="form.processing" :cancel-href="route('templates.index')" :submit-label="t('Save without publishing')" submit-variant="secondary">
            <Button v-if="can.publish" variant="primary" :disabled="!canPublish" @click="publish">{{ isPublished ? t('Published') : t('Publish') }}</Button>
        </FormActions>
    </AppForm>
    <div v-else class="grid gap-4">
        <SignaturePreview v-model:current="isShown" v-bind="preview" />
        <div v-if="can.publish"><Button variant="primary" :disabled="!canPublish" @click="publish">{{ isPublished ? t('Published') : t('Publish') }}</Button></div>
    </div>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-2">
        <AssignmentsForm
            v-if="can.assign && company && assignments"
            :key="JSON.stringify(assignments)"
            :template-id="template.id"
            :company="company"
            :assignments="assignments"
            :department-options="departmentOptions"
            :domain-options="domainOptions"
            :employee-options="employeeOptions"
        />
        <p v-else-if="can.assign && !company" class="rounded-xl border border-line bg-card px-4 py-3 text-sm text-muted">{{ t('To give it to a company, choose the company at the top of the page.') }}</p>
        <VersionsPanel v-if="versions.length" :template-id="template.id" :versions="versions" :can-restore="can.publish" :affected-accounts="affectedAccounts" :unsaved="form.isDirty" @restored="showSaved" />
    </div>
</template>
