<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';

import SelectInput, { type Option } from '@/Components/form/SelectInput.vue';
import TextInput from '@/Components/form/TextInput.vue';
import Toggle from '@/Components/form/Toggle.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';

export interface DomainForm {
    name: string;
    company_id: number | null;
    dkim_selector: string;
    active: boolean;
}

defineProps<{
    form: InertiaForm<DomainForm>;
    companyOptions: Option[];
}>();
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-3">
        <Card :title="t('Domain Information')" class="lg:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <TextInput
                    v-model="form.name"
                    :label="t('Domain name')"
                    required
                    dir="ltr"
                    placeholder="example.com"
                    :maxlength="253"
                    :hint="t('The domain only, without http:// or www.')"
                    :error="form.errors.name"
                />
                <SelectInput
                    v-model="form.company_id"
                    :label="t('Company')"
                    :options="companyOptions"
                    :placeholder="t('Choose a company')"
                    required
                    :error="form.errors.company_id"
                />
                <TextInput
                    v-model="form.dkim_selector"
                    :label="t('DKIM selector')"
                    dir="ltr"
                    placeholder="default"
                    :maxlength="63"
                    :hint="t('The word before ._domainkey in the DKIM record. Leave empty if you do not know it yet.')"
                    :error="form.errors.dkim_selector"
                />
            </div>
        </Card>

        <Card :title="t('Status')">
            <Toggle v-model="form.active" :label="t('Active')" :hint="t('An inactive domain is not checked every day.')" />
        </Card>
    </div>
</template>
