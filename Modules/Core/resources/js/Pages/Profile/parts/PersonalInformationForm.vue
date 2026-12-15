<script setup lang="ts">
import { ref, watch } from 'vue';

import AppForm from '@/Components/form/AppForm.vue';
import ImageUpload, { type ExistingImage } from '@/Components/form/ImageUpload.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';
import { useAppForm } from '@/lib/useAppForm';

const props = defineProps<{ name: string; locale: string; avatar: ExistingImage[]; localeOptions: Option[]; avatarLimits: FileLimits }>();

const form = useAppForm<{
    _method: 'put';
    name: string;
    locale: string;
    avatar: File | null;
    remove_avatar: boolean;
}>('post', route('profile.update'), {
    _method: 'put',
    name: props.name,
    locale: props.locale,
    avatar: null,
    remove_avatar: false,
});

const removedAvatar = ref<(number | string)[]>([]);

watch(removedAvatar, (ids) => (form.remove_avatar = ids.length > 0));

function submit(): void {
    form.submit({
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('avatar', 'remove_avatar');
            removedAvatar.value = [];
        },
    });
}
</script>

<template>
    <Card :title="t('Personal Information')">
        <AppForm :form="form" class="space-y-4" @submit="submit">
            <TextInput v-model="form.name" name="name" :label="t('Name')" required :maxlength="255" autocomplete="name" />
            <SelectInput v-model="form.locale" name="locale" :label="t('Language')" :options="localeOptions" required />
            <ImageUpload
                v-model="form.avatar"
                name="avatar"
                v-model:removed="removedAvatar"
                :label="t('Avatar')"
                :hint="t('JPEG, PNG or WebP, up to 2 MB.')"
                accept="image/jpeg,image/png,image/webp"
                :limits="avatarLimits"
                :existing="avatar"
            />
            <Button type="submit" variant="primary" :loading="form.processing">{{ t('Save') }}</Button>
        </AppForm>
    </Card>
</template>
