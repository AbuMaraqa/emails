<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';

import ColorInput from '@/Components/form/ColorInput.vue';
import Card from '@/Components/ui/Card.vue';
import { t } from '@/lib/i18n';
import { Check } from '@/lib/icons';

import type { SettingsForm } from './types';

defineProps<{ form: InertiaForm<SettingsForm>; colorPresets: string[] }>();
</script>

<template>
    <Card :title="t('Panel appearance')" :description="t('The color of buttons, links and the selected menu item in this panel.')">
        <ColorInput v-model="form.panel_color" name="panel_color" :label="t('Panel color')" :hint="t('Pick a dark enough color: buttons keep white text.')" />
        <div class="mt-3 flex flex-wrap gap-2">
            <button
                v-for="preset in colorPresets"
                :key="preset"
                type="button"
                class="flex size-9 items-center justify-center rounded-lg text-white ring-offset-2 ring-offset-card"
                :class="{ 'ring-2 ring-muted': form.panel_color.toLowerCase() === preset.toLowerCase() }"
                :style="{ backgroundColor: preset }"
                :aria-label="preset"
                :aria-pressed="form.panel_color.toLowerCase() === preset.toLowerCase()"
                @click="form.panel_color = preset"
            >
                <Check v-if="form.panel_color.toLowerCase() === preset.toLowerCase()" class="size-4" />
            </button>
        </div>
    </Card>
</template>
