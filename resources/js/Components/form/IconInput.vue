<script setup lang="ts">
import { computed, ref, useId, type Component } from 'vue';

import { t } from '@/lib/i18n';
import { Eye, EyeClosed } from '@/lib/icons';

import { controlClasses } from './controlClasses';
import Field from './Field.vue';

/**
 * A tall text field with an icon at its start, for the sign-in pages. A password field gets a button
 * at its end that shows or hides what was typed.
 */
const props = withDefaults(
    defineProps<{
        name?: string;
        label: string;
        icon: Component;
        error?: string;
        hint?: string;
        required?: boolean;
        type?: string;
        placeholder?: string;
        autocomplete?: string;
        dir?: 'ltr' | 'rtl' | 'auto';
        autofocus?: boolean;
    }>(),
    { type: 'text' },
);

const model = defineModel<string>({ default: '' });
const id = useId();
const shown = ref(false);
const isPassword = computed(() => props.type === 'password');
const inputType = computed(() => (isPassword.value && shown.value ? 'text' : props.type));
</script>

<template>
    <Field v-slot="{ invalid, describedBy }" :id="id" :name="name" :label="label" :error="error" :hint="hint" :required="required">
        <div class="group/input relative">
            <component
                :is="icon"
                class="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-gray-400 transition-colors group-focus-within/input:text-brand-500 dark:text-gray-500 dark:group-focus-within/input:text-brand-400"
                aria-hidden="true"
            />
            <input
                :id="id"
                v-model="model"
                :type="inputType"
                :placeholder="placeholder"
                :autocomplete="autocomplete"
                :required="required"
                :autofocus="autofocus"
                :dir="dir"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
                :class="[controlClasses, 'h-12 rounded-xl px-12 text-start text-[0.9375rem]']"
            />
            <button
                v-if="isPassword"
                type="button"
                class="absolute end-2 top-1/2 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 focus-visible:shadow-focus-ring focus-visible:outline-none dark:hover:bg-white/5 dark:hover:text-gray-200"
                :aria-label="shown ? t('Hide the password') : t('Show the password')"
                :aria-pressed="shown"
                @click="shown = !shown"
            >
                <EyeClosed v-if="shown" class="size-5" aria-hidden="true" />
                <Eye v-else class="size-5" aria-hidden="true" />
            </button>
        </div>
    </Field>
</template>
