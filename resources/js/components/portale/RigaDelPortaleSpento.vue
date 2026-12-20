<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga che, col portale dei condòmini spento, sta dove l'amministratore cercherebbe ciò che non parte («Pubblica», la programmazione, «Avvisa i
 * destinatari», «Invita»). La frase la manda il server (`PortaleCondomini::perLaPagina()`), la stessa della sua risposta. Chi gestisce le impostazioni ha
 * «Accendi il portale», che porta all'interruttore; gli altri leggono chi lo accende. Mai un rifiuto in silenzio.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PowerOff } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';

export interface StatoDelPortale { acceso: boolean; riga: string | null; url_interruttore: string }

/** `testo` al posto della riga del server, dove ciò che non parte è un altro (l'avviso ai destinatari di una comunicazione già pubblicata). */
const props = defineProps<{ portale: StatoDelPortale; testo?: string }>();

const { hasPermission } = usePermission();
const puoAccenderlo = computed(() => hasPermission([Permission.MANAGE_GENERAL_SETTINGS]));
</script>

<template>
    <div v-if="!props.portale.acceso" class="flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30"
        data-testid="portale-spento">
        <div class="flex min-w-0 items-start gap-2.5">
            <PowerOff class="mt-0.5 h-4 w-4 shrink-0 text-amber-700 dark:text-amber-400" aria-hidden="true" />
            <p class="text-sm leading-snug text-amber-950 dark:text-amber-100">{{ props.testo ?? props.portale.riga }}</p>
        </div>
        <Link v-if="puoAccenderlo" :href="`${props.portale.url_interruttore}#portale-condomini`"
            class="inline-flex h-8 shrink-0 items-center justify-center rounded-md border border-amber-300 bg-white px-3 text-xs font-medium text-amber-900 shadow-sm hover:bg-amber-100 dark:border-amber-800 dark:bg-neutral-900 dark:text-amber-200 dark:hover:bg-neutral-800"
            data-testid="accendi-il-portale">Accendi il portale</Link>
        <p v-else class="shrink-0 text-xs text-amber-800 dark:text-amber-300" data-testid="chi-accende-il-portale">Lo accende chi gestisce le impostazioni dello studio.</p>
    </div>
</template>
