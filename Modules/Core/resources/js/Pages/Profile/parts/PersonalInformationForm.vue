<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import ImageUpload, { type ExistingImage } from '@/Components/form/ImageUpload.vue';
import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';
import { route } from '@/lib/route';

const props = defineProps<{ name: string; locale: string; avatar: ExistingImage[]; localeOptions: Option[] }>();

const form = useForm<{
    _method: 'put';
    name: string;
    locale: string;
    avatar: File | null;
    remove_avatar: boolean;
}>({
    _method: 'put',
    name: props.name,
    locale: props.locale,
    avatar: null,
    remove_avatar: false,
});

const removedAvatar = ref<(number | string)[]>([]);

watch(removedAvatar, (ids) => (form.remove_avatar = ids.length > 0));

function submit(): void {
    form.post(route('profile.update'), {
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
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput v-model="form.name" :label="t('Name')" required :maxlength="255" autocomplete="name" :error="form.errors.name" />
            <SelectInput v-model="form.locale" :label="t('Language')" :options="localeOptions" required :error="form.errors.locale" />
            <ImageUpload
                v-model="form.avatar"
                v-model:removed="removedAvatar"
                :label="t('Avatar')"
                :hint="t('JPEG, PNG or WebP, up to 2 MB.')"
                accept="image/jpeg,image/png,image/webp"
                :existing="avatar"
                :error="form.errors.avatar"
            />
            <Button type="submit" variant="primary" :loading="form.processing">{{ t('Save') }}</Button>
        </form>
    </Card>
</template>
