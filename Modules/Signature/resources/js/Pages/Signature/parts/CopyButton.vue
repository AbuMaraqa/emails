<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';

import Button from '@/Components/ui/Button.vue';
import type { ButtonSize, ButtonVariant } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { CircleCheck, Copy } from '@/lib/icons';

/** Copies, and says "Signature copied" for a moment only once it is on the clipboard. */
const props = withDefaults(defineProps<{ label: string; copy: () => Promise<boolean>; variant?: ButtonVariant; size?: ButtonSize }>(), { variant: 'secondary', size: 'md' });
const emit = defineEmits<{ copied: []; failed: [] }>();

const done = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

async function run(): Promise<void> {
    clearTimeout(timer);
    done.value = await props.copy();

    if (!done.value) {
        emit('failed');

        return;
    }

    emit('copied');
    timer = setTimeout(() => (done.value = false), 3000);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Button :variant="variant" :size="size" @click="run">
        <component :is="done ? CircleCheck : Copy" aria-hidden="true" />
        <span aria-live="polite">{{ done ? t('Signature copied') : label }}</span>
    </Button>
</template>
