<script setup lang="ts">
import { t } from '@/lib/i18n';
import type { TableFilter } from '@/types/table';

import TableFilterField from './TableFilterField.vue';

/**
 * A table's filters laid out above its rows, every one in sight (DataTable's `inline-filters`):
 * for lists people filter all day, where opening a menu each time is in the way.
 */
defineProps<{
    filters: TableFilter[];
    values: Record<string, string>;
    activeCount: number;
}>();

const emit = defineEmits<{ change: [key: string, value: string]; reset: [] }>();
</script>

<template>
    <div class="border-b border-line bg-gray-50/60 px-5 py-4 dark:bg-white/[0.02]">
        <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <TableFilterField v-for="filter in filters" :key="filter.key" :filter="filter" :values="values" @change="(key, value) => emit('change', key, value)" />
        </div>
        <div v-if="activeCount" class="mt-3 flex justify-end">
            <button type="button" class="text-sm text-danger hover:underline" @click="emit('reset')">{{ t('Reset') }}</button>
        </div>
    </div>
</template>
