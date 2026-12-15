<script setup lang="ts">
import { provideFieldGroup } from '@/lib/formFields';

/**
 * Names the fields inside for the error summary (a language tab, a repeater's row) and opens on
 * request: going to a field from the summary fires `open` first. Draws nothing itself.
 */
const props = defineProps<{ label?: string }>();
const emit = defineEmits<{ open: [] }>();

provideFieldGroup(
    () => props.label,
    () => emit('open'),
);
</script>

<template>
    <slot />
</template>
