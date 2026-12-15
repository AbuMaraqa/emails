<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { provideFormFields, type AnyForm } from '@/lib/formFields';
import { trackUnsaved } from '@/lib/unsavedChanges';

import ErrorSummary from './ErrorSummary.vue';

/**
 * Every form of the platform: the summary of errors at the top after a refused save, the checks of
 * each field as the user leaves it, and a warning before unsaved changes are lost.
 *
 *   const form = useAppForm('post', route('companies.store'), { name: '' });
 *
 *   <AppForm :form="form" @submit="form.submit()">
 *       <TextInput v-model="form.name" name="name" :label="t('Name')" />
 *       <FormActions :processing="form.processing" />
 *   </AppForm>
 *
 * - A field's `name` is its key in the form (`translations.ar.name`): it finds its error by it.
 * - With Inertia's plain `useForm` there is no live check: sign-in, passwords and codes.
 * - `:warn-unsaved="false"` where nothing is lost: sign-in, a password, a code.
 */
const props = withDefaults(defineProps<{ form: AnyForm; warnUnsaved?: boolean }>(), { warnUnsaved: true });
const emit = defineEmits<{ submit: [] }>();

const { lines, summarised } = provideFormFields(() => props.form);
const summary = ref<InstanceType<typeof ErrorSummary>>();

// The server refused the save: say what is wrong, and bring the user there.
watch(
    () => props.form.processing,
    async (processing, was) => {
        if (processing || !was || !lines.value.length) return;

        summarised.value = true;
        await nextTick();
        summary.value?.focus();
    },
);

// Once everything is right the card goes, and a later live error stays under its field.
watch(
    () => lines.value.length,
    (count) => {
        if (!count) summarised.value = false;
    },
);

function submit(): void {
    if (!props.form.processing) emit('submit');
}

let stopWarning: (() => void) | undefined;
onMounted(() => {
    if (props.warnUnsaved) stopWarning = trackUnsaved(() => props.form.isDirty);
});
onBeforeUnmount(() => stopWarning?.());
</script>

<template>
    <!-- The server's own messages, in the page's language, instead of the browser's. -->
    <form novalidate @submit.prevent="submit">
        <ErrorSummary v-if="summarised" ref="summary" :lines="lines" />
        <slot />
    </form>
</template>
