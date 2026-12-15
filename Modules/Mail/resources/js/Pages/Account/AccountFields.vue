<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';

import SignatureLanguageFields from './parts/SignatureLanguageFields.vue';

export interface AccountForm {
    local_part: string;
    domain_id: number | null;
    employee_id: number | null;
    type: number;
    status: number;
    quota_mb: number | string | null;
    signature_locales: string[];
    default_signature_locale: string;
}

const props = defineProps<{
    form: InertiaForm<AccountForm>;
    domainOptions: Option[];
    employeeOptions: Option[];
    typeOptions: Option[];
    statusOptions: Option[];
    maxQuotaMb: number;
    locales: { code: string; native: string }[];
}>();

/** AccountType: 2 shared. It is signed by the company, any other by its employee. */
const SHARED = 2;
const signatureHint = computed(() =>
    props.form.type === SHARED ? t('Its signature shows the company\'s details only, whoever is responsible for it.') : t('Its signature shows the employee\'s details. Without an employee, the company\'s.'),
);

/** The address as it will be saved: lower case, `local_part@domain`. */
const address = computed(() => {
    const domain = props.domainOptions.find((option) => option.value === props.form.domain_id)?.label;
    const local = props.form.local_part.trim().toLowerCase();

    return local && domain ? `${local}@${domain}` : null;
});
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-3">
        <Card :title="t('Mail Account Information')" class="lg:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <TextInput
                    v-model="form.local_part"
                    name="local_part"
                    :label="t('Mail address')"
                    required
                    dir="ltr"
                    placeholder="name"
                    :maxlength="64"
                    :hint="t('The part before @. Small English letters, numbers, dots, dashes and underscores.')"
                />
                <SelectInput
                    v-model="form.domain_id"
                    name="domain_id"
                    :label="t('Domain')"
                    :options="domainOptions"
                    :placeholder="t('Choose a domain')"
                    required
                />
                <p class="rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm md:col-span-2">
                    <span class="text-muted">{{ t('Full address') }}:</span>
                    <span v-if="address" dir="ltr" class="ms-1.5 font-medium">{{ address }}</span>
                    <span v-else class="ms-1.5 text-muted">{{ t('Write the address and choose the domain.') }}</span>
                </p>
                <SelectInput
                    v-model="form.employee_id"
                    name="employee_id"
                    :label="t('Employee')"
                    :options="employeeOptions"
                    :placeholder="t('No employee')"
                    :hint="t('The employee who owns the mailbox, or who is responsible for a shared one.')"
                />
                <TextInput
                    v-model="form.quota_mb"
                    name="quota_mb"
                    :label="t('Quota (MB)')"
                    type="number"
                    dir="ltr"
                    min="1"
                    :max="maxQuotaMb"
                    :hint="t('Leave empty if you do not know it.')"
                />
            </div>
        </Card>

        <Card :title="t('Status')">
            <div class="grid gap-4">
                <SelectInput v-model="form.type" name="type" :label="t('Type')" :options="typeOptions" :hint="signatureHint" required />
                <SelectInput v-model="form.status" name="status" :label="t('Status')" :options="statusOptions" required />
                <SignatureLanguageFields :form="form" :locales="locales" />
                <p class="text-sm text-muted">{{ t('This is a record only. Saving it changes nothing on the mail server.') }}</p>
            </div>
        </Card>
    </div>
</template>
