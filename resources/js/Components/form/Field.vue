<script setup lang="ts">
import { computed, ref, useId } from 'vue';

import { useFormField } from '@/lib/formFields';
import { t } from '@/lib/i18n';

/**
 * A label, a control and its message. With a `name` inside an AppForm it finds its own error, is
 * checked when the user leaves it, and the summary brings the user back to it. The control takes
 * `invalid` and `describedBy` from the slot.
 */
const props = defineProps<{
    /** The field's key in the form, like `phone` or `translations.ar.name`. */
    name?: string;
    label?: string;
    /** The field's name in the summary, when its visible title is not `label`. */
    summaryLabel?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    id?: string;
}>();

const root = ref<HTMLElement>();
const messageId = useId();
const field = useFormField({ name: () => props.name, label: () => props.label ?? props.summaryLabel, root, controlId: () => props.id });

const message = computed(() => props.error ?? field.error.value);
const describedBy = computed(() => (message.value || props.hint ? messageId : undefined));
const { isChecking, summarised, onLeave, onEdit } = field;
</script>

<template>
    <div ref="root" data-field class="min-w-0 outline-none" @focusout="onLeave" @input="onEdit" @change="onEdit">
        <label v-if="label" :for="id" class="mb-1.5 block text-sm font-medium text-gray-800 dark:text-gray-200">
            {{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span>
            <span v-if="isChecking" :title="t('Checking')" class="ms-1.5 inline-block size-3 animate-spin rounded-full border border-current border-e-transparent align-[-1px] text-muted" aria-hidden="true" />
        </label>
        <slot :invalid="!!message" :described-by="describedBy" />
        <!-- After a refused save the summary reads the errors out, once. -->
        <p v-if="message" :id="messageId" class="mt-1 text-sm text-danger dark:text-error-400" :role="summarised ? undefined : 'alert'">{{ message }}</p>
        <p v-else-if="hint" :id="messageId" class="mt-1 text-sm text-muted">{{ hint }}</p>
    </div>
</template>
