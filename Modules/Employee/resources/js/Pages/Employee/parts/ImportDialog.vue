<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, useId } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import { controlClasses } from '@/Components/form/controlClasses';
import Field from '@/Components/form/Field.vue';
import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import { fileProblem, type FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { Download } from '@/lib/icons';
import type { OpenedCompany } from '@/lib/openedCompany';
import { route } from '@/lib/route';

/**
 * Upload a CSV to add and update employees of the company the page was opened for, named in the
 * dialog and sent along: the server refuses it when that changed in another tab. The template holds the
 * columns the import reads; the result shows above the list once the page reloads.
 */
const props = defineProps<{ columns: string[]; maxRows: number; company: OpenedCompany | null; fileLimits: FileLimits }>();

const open = defineModel<boolean>('open', { required: true });

const id = useId();
const input = ref<HTMLInputElement>();
const form = useForm<{ file: File | null }>({ file: null });

/** Why the file just chosen was not taken. */
const problem = ref<string | null>(null);

const limits = computed(() => t('Up to :rows rows and 2 MB. Employees are matched by their number: a known number is updated, a new one is added.', { rows: props.maxRows.toLocaleString('en') }));

function pick(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    problem.value = file ? fileProblem(file, props.fileLimits) : null;
    form.file = problem.value ? null : file;
}

function submit(): void {
    form.transform((data) => ({ ...data, company_id: props.company?.id ?? null })).post(route('employees.import'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
            if (input.value) input.value.value = '';
        },
    });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('Import employees')" :description="t('From a CSV file saved as UTF-8.')">
        <AppForm :form="form" class="grid gap-4" @submit="submit">
            <p v-if="company" class="text-sm font-medium text-ink">{{ t('The employees go into :company.', { company: company.name }) }}</p>

            <Field v-slot="{ invalid, describedBy }" :id="id" name="file" :label="t('CSV file')" required :error="problem ?? undefined" :hint="limits">
                <input :id="id" ref="input" type="file" accept=".csv,text/csv" required :aria-invalid="invalid" :aria-describedby="describedBy" :class="[controlClasses, 'py-2']" @change="pick" />
            </Field>

            <div class="rounded-lg border border-line bg-surface px-3.5 py-3 text-sm">
                <p class="mb-2 text-muted">{{ t('The first row must be these columns, in any order:') }}</p>
                <p dir="ltr" class="font-mono text-xs leading-relaxed break-words text-ink">{{ columns.join(', ') }}</p>
                <a :href="route('employees.template')" class="mt-3 inline-flex items-center gap-1.5 font-medium text-brand-600 hover:underline dark:text-brand-400">
                    <Download class="size-4" />{{ t('Download the template') }}
                </a>
            </div>

            <div class="flex justify-end gap-2 border-t border-line pt-4">
                <Button @click="open = false">{{ t('Cancel') }}</Button>
                <Button variant="primary" type="submit" :loading="form.processing" :disabled="!form.file">{{ t('Import') }}</Button>
            </div>
        </AppForm>
    </Modal>
</template>
