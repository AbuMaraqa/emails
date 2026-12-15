<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import DropdownItem from '@/Components/ui/DropdownItem.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import DropdownSeparator from '@/Components/ui/DropdownSeparator.vue';
import { buttonClasses } from '@/lib/buttonClasses';
import { t } from '@/lib/i18n';
import { Buildings, Check, ChevronDown } from '@/lib/icons';
import { route } from '@/lib/route';

interface CompanyOption {
    id: number;
    name: string;
}

const page = usePage();
const companies = computed(() => (page.props.companies as CompanyOption[] | undefined) ?? []);
const current = computed(() => (page.props.currentCompany as CompanyOption | null | undefined) ?? null);
/** Only a Super Admin works in "All companies". */
const canChooseAll = computed(() => ((page.props.auth as { user?: { roles?: string[] } | null }).user?.roles ?? []).includes('Super Admin'));

/** Someone with one company never sees the switcher: there is nothing to switch to. */
const visible = computed(() => companies.value.length > 1 || (canChooseAll.value && companies.value.length > 0));

function choose(id: number | null): void {
    if (id === (current.value?.id ?? null)) return;

    // The page opens again for the new company (see lib/openedCompany).
    router.put(route('current-company.update'), { company_id: id }, { preserveScroll: false, preserveState: false });
}
</script>

<template>
    <DropdownMenu v-if="visible" align="end" content-class="w-64">
        <template #trigger>
            <button type="button" :class="buttonClasses({ variant: 'secondary', size: 'md', class: 'max-w-56 gap-2' })" :aria-label="t('Current company')">
                <Buildings class="size-4.5 shrink-0 text-gray-500 dark:text-gray-400" />
                <span class="truncate">{{ current?.name ?? t('All companies') }}</span>
                <ChevronDown class="size-4 shrink-0 text-gray-400" />
            </button>
        </template>

        <p class="px-2.5 py-1.5 text-xs font-medium text-muted">{{ t('Work in company') }}</p>
        <template v-if="canChooseAll">
            <DropdownItem @select="choose(null)">
                <span class="flex-1 truncate">{{ t('All companies') }}</span>
                <Check v-if="current === null" class="text-brand-500" />
            </DropdownItem>
            <DropdownSeparator />
        </template>
        <DropdownItem v-for="company in companies" :key="company.id" @select="choose(company.id)">
            <span class="flex-1 truncate">{{ company.name }}</span>
            <Check v-if="current?.id === company.id" class="text-brand-500" />
        </DropdownItem>
    </DropdownMenu>
</template>
