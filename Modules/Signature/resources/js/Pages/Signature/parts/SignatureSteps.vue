<script setup lang="ts">
import { computed, ref } from 'vue';

import ChoiceButtons from '@/Components/ui/ChoiceButtons.vue';
import { t } from '@/lib/i18n';

/**
 * Where to paste the signature in each mail program. The names are the programs' own menus in the
 * page's language; they differ a little between versions, so each step says what to look for.
 */
const program = ref('roundcube');

const steps = computed<string[]>(
    () =>
        ({
            roundcube: [
                t('Open Settings, then Identities, and choose your address.'),
                t('Go to the signature and turn on "HTML signature" if it is off.'),
                t('Paste the signature in its box, then press Save.'),
                t('So that it shows with its images when you write: Settings, then Preferences, then Composing Messages, and set "Compose HTML messages" to always.'),
            ],
            outlook: [
                t('Open the Outlook settings and search them for the word "signature".'),
                t('Make a new signature and paste it in the box.'),
                t('Choose it for new messages and for replies, then save.'),
            ],
            gmail: [
                t('Press the gear at the top, then open all the settings.'),
                t('In "General" go down to "Signature", make a new one and paste it in the box.'),
                t('Choose it for new messages and for replies, then save the changes at the bottom of the page.'),
            ],
        })[program.value] ?? [],
);
</script>

<template>
    <div class="grid gap-3">
        <ChoiceButtons
            v-model="program"
            class="justify-self-start"
            :label="t('Your mail program')"
            :options="[
                { value: 'roundcube', label: t('Webmail (Roundcube)') },
                { value: 'outlook', label: 'Outlook' },
                { value: 'gmail', label: 'Gmail' },
            ]"
        />
        <ol class="grid list-decimal gap-1.5 ps-5 text-sm leading-6 marker:text-muted">
            <li v-for="step in steps" :key="step">{{ step }}</li>
        </ol>
        <p class="text-sm text-muted">{{ t('The names may differ a little in your version.') }}</p>
    </div>
</template>
