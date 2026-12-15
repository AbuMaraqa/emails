<script setup lang="ts">
import { computed } from 'vue';

import ColorInput from '@/Components/form/ColorInput.vue';
import { t } from '@/lib/i18n';

/** A colour that is the company's own (null) until another one is chosen. */
const props = defineProps<{ name: string; label: string; companyColor: string }>();

const model = defineModel<string | null>({ required: true });
const shown = computed({
    get: () => model.value ?? props.companyColor,
    set: (color) => (model.value = color === '' ? null : color),
});
</script>

<template>
    <div>
        <ColorInput v-model="shown" :name="name" :label="label" />
        <button v-if="model !== null" type="button" class="mt-1 text-sm text-brand-600 hover:underline dark:text-brand-400" @click="model = null">{{ t('Back to the company color') }}</button>
    </div>
</template>
