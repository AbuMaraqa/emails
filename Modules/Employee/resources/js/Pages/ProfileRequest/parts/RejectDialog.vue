<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import TextareaInput from '@/Components/form/TextareaInput.vue';
import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

/** Refuse a request, with a note the employee reads in their own area. */
const props = defineProps<{ request: { id: number; employee: string } }>();

const open = defineModel<boolean>('open', { required: true });
const form = useForm<{ note: string }>({ note: '' });

function submit(): void {
    form.post(route('profile-requests.reject', props.request.id), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('Reject the changes of :name', { name: request.employee })" :description="t('The employee\'s details stay as they are.')">
        <form class="grid gap-4" @submit.prevent="submit">
            <TextareaInput v-model="form.note" :label="t('Note to the employee')" :hint="t('Optional. The employee sees it on their page.')" :maxlength="1000" :error="form.errors.note" />
            <div class="flex justify-end gap-2 border-t border-line pt-4">
                <Button @click="open = false">{{ t('Cancel') }}</Button>
                <Button variant="primary" type="submit" :loading="form.processing">{{ t('Reject') }}</Button>
            </div>
        </form>
    </Modal>
</template>
