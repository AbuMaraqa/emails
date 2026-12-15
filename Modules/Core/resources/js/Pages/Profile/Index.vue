<script setup lang="ts">
import type { ExistingImage } from '@/Components/form/ImageUpload.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';

import PasswordForm from './parts/PasswordForm.vue';
import PersonalInformationForm from './parts/PersonalInformationForm.vue';
import ProfileHeader from './parts/ProfileHeader.vue';
import TwoFactorPanel, { type TwoFactorState } from './parts/TwoFactorPanel.vue';

defineOptions({ layout: AdminLayout });

defineProps<{
    profile: {
        name: string;
        email: string;
        locale: string;
        avatar_url: string;
        avatar: ExistingImage[];
        roles: string[];
    };
    localeOptions: Option[];
    avatarLimits: FileLimits;
    twoFactor: TwoFactorState | null;
}>();
</script>

<template>
    <PageHeader :title="t('Profile')" />
    <div class="space-y-4">
        <ProfileHeader :name="profile.name" :email="profile.email" :avatar-url="profile.avatar_url" :roles="profile.roles" />
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <PersonalInformationForm :name="profile.name" :locale="profile.locale" :avatar="profile.avatar" :avatar-limits="avatarLimits" :locale-options="localeOptions" />
            <div class="space-y-4">
                <PasswordForm />
                <TwoFactorPanel v-if="twoFactor" :state="twoFactor" />
            </div>
        </div>
    </div>
</template>
