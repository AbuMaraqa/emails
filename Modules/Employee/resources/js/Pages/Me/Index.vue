<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import type { ExistingImage } from '@/Components/form/ImageUpload.vue';
import type { Option } from '@/Components/form/SelectInput.vue';
import Badge from '@/Components/ui/Badge.vue';
import Card from '@/Components/ui/Card.vue';
import EmployeeLayout from '@/Layouts/EmployeeLayout.vue';
import type { FileLimits } from '@/lib/fileLimits';
import { t } from '@/lib/i18n';
import { Buildings, ExternalLink, Letter, Phone, Smartphone, UserRound } from '@/lib/icons';

import SignatureCard from '@modules/Signature/resources/js/Pages/Signature/parts/SignatureCard.vue';
import type { AccountSignature } from '@modules/Signature/resources/js/Pages/Signature/parts/types';
import ProfileForm, { type LastRequest, type ProfileValues } from './parts/ProfileForm.vue';

defineOptions({ layout: EmployeeLayout });

interface Profile {
    name: string;
    names: { code: string; native: string; dir: 'rtl' | 'ltr'; name: string }[];
    photo_url: string | null;
    job_title: string | null;
    work_location: string | null;
    department: string | null;
    company: string | null;
    email: string;
    work_phone: string | null;
    mobile_phone: string | null;
    extension: string | null;
    website: string | null;
    social_links: { platform: number; label: string; url: string }[];
}

interface MailAccount {
    email: string;
    type: number;
    type_label: string;
    status: number;
    status_label: string;
    quota_mb: number | null;
}

const props = defineProps<{
    employee: Profile;
    accounts: MailAccount[];
    signatures: AccountSignature[];
    form: ProfileValues;
    proposedPhoto: ExistingImage[];
    approvalRequired: boolean;
    lastRequest: LastRequest | null;
    platformOptions: Option[];
    photoLimits: FileLimits;
}>();

/** AccountStatus: 1 active, 2 suspended, 9 deleted on the server, 0 pending. */
function statusTone(status: number): 'success' | 'warning' | 'danger' | 'neutral' {
    return ({ 1: 'success', 2: 'warning', 9: 'danger' } as const)[status as 1 | 2 | 9] ?? 'neutral';
}

/** The phones and the extension, only those the employee has. */
const contacts = computed(() =>
    [
        { key: 'mobile', label: t('Mobile phone'), value: props.employee.mobile_phone, icon: Smartphone },
        { key: 'work', label: t('Work phone'), value: props.employee.work_phone, icon: Phone },
        { key: 'extension', label: t('Extension'), value: props.employee.extension, icon: Phone },
    ].filter((item) => item.value),
);
</script>

<template>
    <Head :title="t('My profile')" />

    <div class="grid gap-6">
        <Card>
            <div class="flex flex-col items-center gap-5 text-center sm:flex-row sm:text-start">
                <span class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-full border border-line bg-surface">
                    <img v-if="employee.photo_url" :src="employee.photo_url" alt="" width="96" height="96" class="size-full object-cover" />
                    <UserRound v-else class="size-10 text-gray-400" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-xl font-semibold text-gray-900 dark:text-white">{{ employee.name }}</h1>
                    <p v-if="employee.job_title" class="mt-1 text-muted">{{ employee.job_title }}</p>
                    <p class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm text-muted sm:justify-start">
                        <span v-if="employee.company" class="inline-flex items-center gap-1.5"><Buildings class="size-4" />{{ employee.company }}</span>
                        <span v-if="employee.department">{{ employee.department }}</span>
                        <span v-if="employee.work_location">{{ employee.work_location }}</span>
                    </p>
                </div>
            </div>
        </Card>

        <Card v-if="signatures.length" :title="t('My signature')" :description="t('It shows under the messages you send. Copy it once, and put it in your mail.')"><SignatureCard :accounts="signatures" /></Card>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <Card :title="t('Contact details')">
                <dl class="grid gap-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="flex items-center gap-2 text-muted"><Letter class="size-4" />{{ t('Email') }}</dt>
                        <dd dir="ltr" class="truncate font-medium">{{ employee.email }}</dd>
                    </div>
                    <div v-for="item in contacts" :key="item.key" class="flex items-center justify-between gap-3">
                        <dt class="flex items-center gap-2 text-muted"><component :is="item.icon" class="size-4" />{{ item.label }}</dt>
                        <dd dir="ltr" class="tabular font-medium">{{ item.value }}</dd>
                    </div>
                    <div v-if="employee.website" class="flex items-center justify-between gap-3">
                        <dt class="text-muted">{{ t('Website') }}</dt>
                        <dd dir="ltr" class="truncate"><a :href="employee.website" target="_blank" rel="noopener noreferrer" class="text-brand-600 hover:underline dark:text-brand-400">{{ employee.website }}</a></dd>
                    </div>
                </dl>
            </Card>

            <Card :title="t('Names')">
                <dl class="grid gap-3 text-sm">
                    <div v-for="item in employee.names" :key="item.code" class="flex items-center justify-between gap-3">
                        <dt class="text-muted">{{ item.native }}</dt>
                        <dd :dir="item.dir" :lang="item.code" class="font-medium">{{ item.name }}</dd>
                    </div>
                </dl>
            </Card>
        </div>

        <Card :title="t('My mail accounts')">
            <ul v-if="accounts.length" class="divide-y divide-line">
                <li v-for="account in accounts" :key="account.email" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <span class="flex min-w-0 items-center gap-2.5">
                        <Letter class="size-4.5 shrink-0 text-muted" />
                        <span dir="ltr" class="truncate font-medium">{{ account.email }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-2 text-sm">
                        <Badge>{{ account.type_label }}</Badge>
                        <Badge :tone="statusTone(account.status)" dot>{{ account.status_label }}</Badge>
                        <span v-if="account.quota_mb" class="tabular text-muted" dir="ltr">{{ account.quota_mb.toLocaleString('en') }} MB</span>
                    </span>
                </li>
            </ul>
            <p v-else class="text-sm text-muted">{{ t('No mail accounts are linked to you yet.') }}</p>
        </Card>

        <Card v-if="employee.social_links.length" :title="t('Links')">
            <ul class="flex flex-wrap gap-2">
                <li v-for="link in employee.social_links" :key="link.url">
                    <a :href="link.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-3 py-1.5 text-sm hover:bg-surface">
                        <ExternalLink class="size-4" />{{ link.label }}
                    </a>
                </li>
            </ul>
        </Card>

        <ProfileForm :values="form" :proposed-photo="proposedPhoto" :approval-required="approvalRequired" :last-request="lastRequest" :platform-options="platformOptions" :photo-limits="photoLimits" />
    </div>
</template>
