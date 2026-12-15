<script setup lang="ts">
import { computed, watch } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import Field from '@/Components/form/Field.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

import PermissionGroupField from './PermissionGroupField.vue';
import type { PermissionGroup, RoleRow } from './types';

const props = defineProps<{ role: RoleRow | null; permissionGroups: PermissionGroup[] }>();

const open = defineModel<boolean>('open', { required: true });

const form = useAppForm<{ name: string; permissions: number[] }>(
    () => (props.role ? 'put' : 'post'),
    () => (props.role ? route('roles.update', props.role.id) : route('roles.store')),
    { name: '', permissions: [] },
);

watch(
    open,
    (isOpen) => {
        if (!isOpen) return;
        // The role's own values are where the form starts: nothing is unsaved yet.
        form.defaults({ name: props.role?.name ?? '', permissions: [...(props.role?.permissions ?? [])] });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const allIds = computed(() => props.permissionGroups.flatMap((group) => group.permissions.map((permission) => permission.id)));
const allChosen = computed(() => allIds.value.length > 0 && allIds.value.every((id) => form.permissions.includes(id)));

function toggleAll(): void {
    form.permissions = allChosen.value ? [] : [...allIds.value];
}

function submit(): void {
    form.submit({ preserveScroll: true, onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Modal v-model:open="open" :title="role ? t('Edit Role') : t('Create Role')" width="max-w-4xl">
        <AppForm id="role-form" :form="form" class="space-y-5" @submit="submit">
            <div class="grid items-start gap-4 md:grid-cols-2">
                <TextInput v-model="form.name" name="name" :label="t('Role Name')" required :maxlength="50" :disabled="role?.protected" />
                <label class="flex items-center gap-2 text-sm font-medium text-ink md:pt-9">
                    <input type="checkbox" class="size-4 rounded" :checked="allChosen" @change="toggleAll" />
                    {{ t('Select All Permissions') }}
                </label>
            </div>

            <Field name="permissions" :summary-label="t('Assign Permissions')">
                <h3 class="text-sm font-semibold text-ink">{{ t('Assign Permissions') }}</h3>
                <p class="mb-3 text-sm text-muted">{{ t('Permissions are grouped by feature. Open only the group you want to edit.') }}</p>
                <div class="grid items-start gap-3 md:grid-cols-2">
                    <PermissionGroupField v-for="group in permissionGroups" :key="group.key" v-model="form.permissions" :group="group" />
                </div>
            </Field>
        </AppForm>
        <template #footer>
            <Button @click="open = false">{{ t('Cancel') }}</Button>
            <Button variant="primary" type="submit" form="role-form" :loading="form.processing">{{ t('Save') }}</Button>
        </template>
    </Modal>
</template>
