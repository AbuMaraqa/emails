<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import ImageUpload, { type ExistingImage } from '@/Components/form/ImageUpload.vue';
import Repeater from '@/Components/form/Repeater.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

export interface ProfileValues {
    work_phone: string | null;
    mobile_phone: string | null;
    extension: string | null;
    social_links: { platform: number | null; url: string }[];
}

export interface LastRequest {
    status: number;
    review_note: string | null;
    created_at: string;
    reviewed_at: string | null;
}

/**
 * The few details employees change themselves, with the state of their last request. While one
 * waits, the form holds what it asked for; sending again replaces it.
 */
const props = defineProps<{
    values: ProfileValues;
    proposedPhoto: ExistingImage[];
    approvalRequired: boolean;
    lastRequest: LastRequest | null;
    platformOptions: Option[];
    photoLimits: FileLimits;
}>();

/** In a variable: vue-tsc misreads https:// inside a slot as a comment. */
const linkPlaceholder = 'https://';

const form = useAppForm('post', route('me.update'), {
    _method: 'put',
    work_phone: props.values.work_phone ?? '',
    mobile_phone: props.values.mobile_phone ?? '',
    extension: props.values.extension ?? '',
    social_links: props.values.social_links.map((link) => ({ ...link })),
    photo: null as File | null,
    remove_photo: false,
});

// An empty list does not exist in multipart, so "no links" is sent as an empty text.
form.transform((data) => ({ ...data, social_links: data.social_links.length ? data.social_links : ('' as never) }));

const removedPhoto = ref<(number | string)[]>([]);
watch(removedPhoto, (ids) => (form.remove_photo = ids.length > 0));

/** ProfileRequestStatus: 0 waiting, 1 approved, 2 rejected. */
const state = computed(() => {
    const last = props.lastRequest;

    if (!last) return null;
    if (last.status === 0) {
        return {
            text: t('Your changes of :date are waiting for approval. If you send the form again, the new changes replace them.', { date: last.created_at }),
            classes: 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400',
        };
    }
    if (last.status === 2) {
        return { text: t('Your changes of :date were not approved.', { date: last.created_at }), classes: 'bg-error-50 text-error-700 dark:bg-error-500/10 dark:text-error-400' };
    }

    return { text: t('Your changes of :date were approved.', { date: last.created_at }), classes: 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400' };
});

// The photo goes as multipart: PUT is sent as POST with `_method`. Saved: the form starts again from
// the new page.
function submit(): void {
    form.submit({
        forceFormData: true,
        preserveScroll: true,
        preserveState: 'errors',
    });
}
</script>

<template>
    <Card
        :title="t('Change my details')"
        :description="approvalRequired ? t('Your company reviews the changes before they show.') : t('The changes show as soon as you save.')"
    >
        <AppForm :form="form" class="grid gap-5" @submit="submit">
            <div v-if="state" role="status" class="rounded-lg px-3.5 py-2.5 text-sm" :class="state.classes">
                <p>{{ state.text }}</p>
                <p v-if="lastRequest?.review_note" class="mt-1 whitespace-pre-line">{{ t('Note') }}: {{ lastRequest.review_note }}</p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <TextInput v-model="form.mobile_phone" name="mobile_phone" :label="t('Mobile phone')" type="tel" dir="ltr" :maxlength="20" />
                <TextInput v-model="form.work_phone" name="work_phone" :label="t('Work phone')" type="tel" dir="ltr" :maxlength="20" />
                <TextInput v-model="form.extension" name="extension" :label="t('Extension')" dir="ltr" :maxlength="10" />
            </div>

            <ImageUpload
                v-model="form.photo"
                name="photo"
                v-model:removed="removedPhoto"
                :label="t('New photo')"
                :hint="t('A clear face photo, PNG, JPEG or WebP, up to 5 MB and at least 200 × 200 pixels. The middle square is used.')"
                accept="image/jpeg,image/png,image/webp"
                :limits="photoLimits"
                :existing="proposedPhoto"
            />

            <Repeater v-model="form.social_links" name="social_links" :label="t('Links')" :item-label="(_, index) => t('Link :number', { number: index + 1 })" :new-item="() => ({ platform: 1, url: '' })" :add-label="t('Add link')" :empty-text="t('No links yet.')" :max="10">
                <template #item="{ item, field }">
                    <div class="grid gap-4 md:grid-cols-3">
                        <SelectInput v-model="item.platform" :name="field('platform')" :label="t('Platform')" :options="platformOptions" required />
                        <TextInput v-model="item.url" :name="field('url')" class="md:col-span-2" :label="t('Link')" type="url" dir="ltr" :placeholder="linkPlaceholder" required :maxlength="2048" />
                    </div>
                </template>
            </Repeater>

            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                <Button type="submit" variant="primary" :loading="form.processing">{{ approvalRequired ? t('Send for approval') : t('Save') }}</Button>
                <p class="text-sm text-muted">{{ t('To change your name, job title or department, ask your company\'s admin.') }}</p>
            </div>
        </AppForm>
    </Card>
</template>
