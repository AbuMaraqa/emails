<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import AppForm from '@/Components/form/AppForm.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import { t } from '@/lib/i18n';

/** One sensitive two-factor step: asks for the password, then calls the route. */
const props = defineProps<{ url: string; method?: 'post' | 'delete'; label: string; danger?: boolean }>();

const form = useForm({ password: '' });

function submit(): void {
    form.submit(props.method ?? 'post', props.url, { preserveScroll: true, onFinish: () => form.reset() });
}
</script>

<template>
    <AppForm :form="form" :warn-unsaved="false" class="space-y-3" @submit="submit">
        <TextInput v-model="form.password" name="password" :label="t('Current Password')" type="password" dir="ltr" required autocomplete="current-password" />
        <Button type="submit" :variant="danger ? 'danger' : 'primary'" :loading="form.processing">{{ label }}</Button>
    </AppForm>
</template>
