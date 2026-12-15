<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import MultiSelect from '@/Components/form/MultiSelect.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';
import { CircleAlert } from '@/lib/icons';

export interface UserForm {
    name: string;
    email: string;
    password?: string;
    status: number;
    locale: string;
    /** One role per user: its stored name. */
    role: string | null;
    /** The companies the account may manage, among those the signed-in admin manages. */
    companies: number[];
}

const props = defineProps<{
    form: InertiaForm<UserForm>;
    roleOptions: Option[];
    statusOptions: Option[];
    localeOptions: Option[];
    companyOptions: Option[];
    editing?: boolean;
    /** The account also works in companies the signed-in admin does not manage: only the companies change here. */
    locked?: boolean;
}>();

/** The list's own error, or the first one about a single company in it. */
const companiesError = computed(() => {
    const errors = props.form.errors as Record<string, string | undefined>;

    return errors.companies ?? Object.entries(errors).find(([key]) => key.startsWith('companies.'))?.[1];
});
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-3">
        <Card class="lg:col-span-2" :title="t('User Information')">
            <p v-if="locked" class="mb-4 flex items-start gap-2.5 rounded-lg border border-line bg-surface px-3.5 py-3 text-sm">
                <CircleAlert class="mt-0.5 size-4.5 shrink-0 text-muted" />
                <span>{{ t('This person also works in other companies. You can only add or remove your companies here. Ask a Super Admin to change the rest.') }}</span>
            </p>
            <div class="grid gap-4 md:grid-cols-2">
                <TextInput v-model="form.name" :label="t('Name')" required :disabled="locked" :maxlength="255" :error="form.errors.name" />
                <TextInput v-model="form.email" :label="t('Email')" type="email" dir="ltr" required :disabled="locked" :maxlength="255" autocomplete="off" :error="form.errors.email" />
                <TextInput
                    v-if="!editing"
                    v-model="form.password"
                    :label="t('Password')"
                    type="password"
                    dir="ltr"
                    required
                    autocomplete="new-password"
                    :error="form.errors.password"
                />
                <SelectInput v-model="form.locale" :label="t('Language')" :options="localeOptions" required :disabled="locked" :error="form.errors.locale" />
                <SelectInput v-model="form.status" :label="t('Status')" :options="statusOptions" required :disabled="locked" :error="form.errors.status" />
            </div>
        </Card>

        <div class="grid content-start gap-4">
            <Card :title="t('Role')">
                <SelectInput v-model="form.role" :options="roleOptions" required :disabled="locked" :placeholder="t('Select Role')" :error="form.errors.role" />
            </Card>

            <Card :title="t('Companies')">
                <p v-if="form.role === 'Super Admin'" class="text-sm text-muted">{{ t('A Super Admin reaches every company.') }}</p>
                <MultiSelect
                    v-else
                    v-model="form.companies as (string | number)[]"
                    :options="companyOptions"
                    :required="!locked"
                    :placeholder="t('Select companies')"
                    :hint="t('The account sees and manages only these companies.')"
                    :error="companiesError"
                />
            </Card>
        </div>
    </div>
</template>
