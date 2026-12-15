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
    roles: string[];
}

const props = defineProps<{
    form: InertiaForm<UserForm>;
    roleOptions: Option[];
    statusOptions: Option[];
    localeOptions: Option[];
    editing?: boolean;
}>();

/** A failure on one chosen role arrives as `roles.0`. */
const rolesError = computed(() => {
    const errors = props.form.errors as Record<string, string | undefined>;
    return errors.roles ?? Object.entries(errors).find(([key]) => key.startsWith('roles.'))?.[1];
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

        <Card :title="t('Roles')">
            <MultiSelect v-model="form.roles" :options="roleOptions" required :placeholder="t('Select Roles')" :error="rolesError" />
        </Card>
    </div>
</template>
