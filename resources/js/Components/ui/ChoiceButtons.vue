<script setup lang="ts">
/** A few choices side by side, one of them on: the view of a preview, the language of a text. */
defineProps<{ label: string; options: { value: string; label: string }[] }>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div role="group" :aria-label="label" class="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-white/5">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="h-8 rounded-md px-3 text-[13px] font-medium text-gray-500 transition-colors outline-none hover:text-gray-900 focus-visible:shadow-focus-ring aria-pressed:bg-card aria-pressed:text-gray-900 aria-pressed:shadow-theme-xs dark:text-gray-400 dark:hover:text-white dark:aria-pressed:bg-white/10 dark:aria-pressed:text-white"
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
