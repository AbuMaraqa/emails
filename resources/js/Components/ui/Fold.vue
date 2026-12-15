<script setup lang="ts">
import { useId } from 'vue';

import FieldGroup from '@/Components/form/FieldGroup.vue';
import { ChevronDown } from '@/lib/icons';

/**
 * What most people never need, behind one line: closed until it is opened. The fields inside keep
 * their values while it is closed, and the error summary opens it to reach one of them.
 */
defineProps<{ title: string; description?: string }>();

const open = defineModel<boolean>('open', { default: false });
const id = useId();
</script>

<template>
    <section>
        <button type="button" class="flex w-full items-center justify-between gap-3 rounded-lg py-1 text-start outline-none focus-visible:shadow-focus-ring" :aria-expanded="open" :aria-controls="id" @click="open = !open">
            <span>
                <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ title }}</span>
                <span v-if="description" class="mt-0.5 block text-sm text-muted">{{ description }}</span>
            </span>
            <ChevronDown class="size-4.5 shrink-0 text-muted transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
        </button>
        <div v-show="open" :id="id" class="pt-4">
            <FieldGroup @open="open = true"><slot /></FieldGroup>
        </div>
    </section>
</template>
