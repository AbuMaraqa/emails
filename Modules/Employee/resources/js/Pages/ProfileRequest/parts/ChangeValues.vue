<script setup lang="ts">
export interface ChangeValue {
    platform: string | null;
    text: string;
}

/** One side of a change: a phone, or links one under the other. */
defineProps<{ values: ChangeValue[] }>();
</script>

<template>
    <span v-if="!values.length" class="text-muted">—</span>
    <ul v-else class="grid gap-1">
        <li v-for="(value, index) in values" :key="index" class="min-w-0">
            <template v-if="value.platform">
                <span class="block text-xs text-muted">{{ value.platform }}</span>
                <a :href="value.text" target="_blank" rel="noopener noreferrer" dir="ltr" class="block break-all text-brand-600 hover:underline dark:text-brand-400">{{ value.text }}</a>
            </template>
            <span v-else dir="ltr" class="tabular">{{ value.text }}</span>
        </li>
    </ul>
</template>
