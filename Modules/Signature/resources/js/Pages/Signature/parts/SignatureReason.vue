<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

import Button from '@/Components/ui/Button.vue';
import type { ButtonSize } from '@/lib/buttonClasses';

import type { SignatureReason } from './types';

/** Why a signature is missing or not up to date, and what mends it: a page to open, or another try. */
const props = defineProps<{ reason: SignatureReason; size?: ButtonSize }>();

const sending = ref(false);

function send(): void {
    router.post(props.reason.action!.url, {}, { preserveScroll: true, preserveState: true, onStart: () => (sending.value = true), onFinish: () => (sending.value = false) });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <p class="text-sm text-muted">{{ reason.text }}</p>
        <Button v-if="reason.action?.method === 'post'" :size="size" :loading="sending" @click="send">{{ reason.action.label }}</Button>
        <Button v-else-if="reason.action" :size="size" :href="reason.action.url">{{ reason.action.label }}</Button>
    </div>
</template>
