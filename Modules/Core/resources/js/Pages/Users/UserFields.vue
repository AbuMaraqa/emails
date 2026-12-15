<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import MultiSelect from '@/Components/form/MultiSelect.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';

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
            <div class="grid gap-4 md:grid-cols-2">
                <TextInput v-model="form.name" :label="t('Name')" required :maxlength="255" :error="form.errors.name" />
                <TextInput v-model="form.email" :label="t('Email')" type="email" dir="ltr" required :maxlength="255" autocomplete="off" :error="form.errors.email" />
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
                <SelectInput v-model="form.locale" :label="t('Language')" :options="localeOptions" required :error="form.errors.locale" />
                <SelectInput v-model="form.status" :label="t('Status')" :options="statusOptions" required :error="form.errors.status" />
            </div>
        </Card>

        <div class="grid content-start gap-4">
            <Card :title="t('Role')">
                <SelectInput v-model="form.role" :options="roleOptions" required :placeholder="t('Select Role')" :error="form.errors.role" />
            </Card>

            <Card :title="t('Companies')">
                <p v-if="form.role === 'Super Admin'" class="text-sm text-muted">{{ t('A Super Admin reaches every company.') }}</p>
                <MultiSelect
                    v-else
                    v-model="form.companies as (string | number)[]"
                    :options="companyOptions"
                    required
                    :placeholder="t('Select companies')"
                    :hint="t('The account sees and manages only these companies.')"
                    :error="companiesError"
                />
            </Card>
        </div>
    </div>
</template>
