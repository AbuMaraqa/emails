<script setup lang="ts">
import { ref, useId } from 'vue';

import { useFormField } from '@/lib/formFields';

import Switch from '../ui/Switch.vue';

const props = defineProps<{ name?: string; label?: string; hint?: string; disabled?: boolean; ariaLabel?: string }>();

const model = defineModel<boolean>();
const id = useId();
const root = ref<HTMLElement>();
const { error, summarised, onLeave } = useFormField({ name: () => props.name, label: () => props.label ?? props.ariaLabel, root, controlId: () => id });
</script>

<template>
    <div ref="root" class="flex items-start gap-3 outline-none" @focusout="onLeave">
        <Switch :id="id" v-model="model" :disabled="disabled" :aria-label="ariaLabel" :aria-invalid="!!error" :aria-describedby="error ? `${id}-message` : undefined" class="mt-0.5" />
        <div v-if="label || error">
            <label v-if="label" :for="id" class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ label }}</label>
            <p v-if="error" :id="`${id}-message`" class="text-sm text-danger dark:text-error-400" :role="summarised ? undefined : 'alert'">{{ error }}</p>
            <p v-else-if="hint" class="text-sm text-muted">{{ hint }}</p>
        </div>
    </div>
</template>
